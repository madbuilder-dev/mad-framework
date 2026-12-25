<?php

namespace Mad\Ai;

use Laravel\Ai\Exceptions\StreamErrorException;
use Laravel\Ai\Streaming\Events\Error as AiError;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Mad\I18n\MadLang;

/**
 * AgentRunner — roda um turno do agente e mapeia o stream do laravel/ai para o
 * contrato SSE do iframe.
 *
 * O laravel/ai roda o loop de tools internamente (gateway): a cada tool_use ele
 * chama tool->handle(). As nossas tools ja emitem block / tool_use_end como
 * efeito colateral. Aqui so iteramos os eventos e proxyamos:
 *   - TextDelta → sink->textDelta  (fonte do text_delta, 1:1)
 *   - Error     → sink->error
 *   - StreamStart → modelo que respondeu (o provedor informa no stream; no
 *     tool-loop vale o da última rodada) → AgentResult->model
 *   - aborto do cliente → para a iteracao (corta custo de token)
 *
 * Retorna um AgentResult {text, usage, aborted}: o texto agregado (para o
 * historico), o consumo de tokens (StreamableAgentResponse->usage, combinado de
 * todas as iteracoes do tool-loop) e se houve abort. O usage so e lido apos a
 * iteracao completar. Resposta que para antes do fim, por corte do provedor ou
 * porque o cliente saiu, leva o consumo dos passos ja concluidos (AiTurnUsage).
 *
 * Excecao num passo seguinte (limite do provedor, queda de conexao) continua
 * subindo para quem chamou; antes disso, `$onFailure` recebe o consumo dos
 * passos concluidos, se houver algum.
 */
final class AgentRunner
{
    /** @param (\Closure(AgentResult): void)|null $onFailure */
    public function __construct(private SseSink $sink, private ?\Closure $onFailure = null)
    {
    }

    /**
     * @param array<int, object> $history  mensagens (UserMessage/AssistantMessage)
     * @param array<int, \Laravel\Ai\Contracts\Tool> $tools
     * @param string $context contexto volátil do turno (data de hoje/fuso) — vai
     *                        antes da pergunta nesta mensagem; o histórico
     *                        persistido guarda só a pergunta
     */
    public function run(string $system, array $history, array $tools, string $userMessage, string $context = ''): AgentResult
    {
        $agent   = new EmbedAgent($system, $history, $tools);
        $text    = '';
        $sink    = $this->sink;
        $aborted = false;
        $model   = null;

        AiCallCost::reset(); // custo do turno = soma das chamadas a partir daqui

        $prompt   = trim($context) !== '' ? $context . "\n\n" . $userMessage : $userMessage;
        $response = $agent->stream($prompt, provider: MadAi::provider(), model: MadAi::model());

        $errored = false;
        $partial = null;
        AiTurnUsage::start($response->invocationId);
        try {
            $response->each(function ($event) use (&$text, &$aborted, &$errored, &$model, $sink): bool {
                if ($sink->aborted()) {
                    $aborted = true;

                    return false; // interrompe a iteracao (corta custo de token)
                }

                if ($event instanceof TextDelta) {
                    $text .= $event->delta;
                    $sink->textDelta($event->delta);
                } elseif ($event instanceof StreamStart) {
                    $model = trim($event->model) !== '' ? $event->model : $model;
                } elseif ($event instanceof AiError) {
                    $errored = true;
                    $sink->error((string) ($event->message ?? 'Erro no modelo de IA.'));
                }

                return true;
            });
        } catch (StreamErrorException $e) {
            // laravel/ai 1.0: depois do evento Error o passo termina em excecao.
            // O erro ja foi pro iframe pelo evento; deixar subir fazia o
            // controller somar um 2o erro generico e descartar o turno.
            // Sem Error junto, o provedor encerrou a resposta antes do fim: a
            // frase do SDK e em ingles e nao diz o que fazer.
            if (! $errored && $e->error === null) {
                $sink->replyCut(MadLang::t('mad.ai.reply_cut'), trim($text) !== '');
            } elseif (! $errored) {
                $sink->error($e->getMessage() !== '' ? $e->getMessage() : 'Erro no modelo de IA.');
            }

            $usage = AiTurnUsage::take($response->invocationId);

            return new AgentResult($text, $usage, $aborted, $model, partial: $usage !== null);
        } catch (\Throwable $e) {
            $usage = AiTurnUsage::take($response->invocationId);
            if ($usage !== null && $this->onFailure !== null) {
                ($this->onFailure)(new AgentResult($text, $usage, $aborted, $model, partial: true));
            }

            throw $e;
        } finally {
            $partial = AiTurnUsage::take($response->invocationId);
        }

        // ->usage so e populado quando a iteracao completa (getIterator combina o
        // usage de todos os StreamEnd). Em abort a iteracao para e a propriedade
        // tipada fica nao-inicializada: valem os passos ja concluidos.
        $usage = $aborted ? $partial : ($response->usage ?? null);

        return new AgentResult($text, $usage, $aborted, $model);
    }
}
