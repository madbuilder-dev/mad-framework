<?php

namespace Mad\Ai\Http;

use Illuminate\Http\Request;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\UserMessage;
use Mad\Ai\AgentResult;
use Mad\Ai\AgentRunner;
use Mad\Ai\ChatStorage;
use Mad\Ai\ConfirmCoordinator;
use Mad\Ai\Console\AgentConsolePromptAssembler;
use Mad\Ai\Console\SystemToolExecutor;
use Mad\Ai\Console\SystemToolRegistry;
use Mad\Ai\Console\ToolAuditStore;
use Mad\Ai\ConversationStore;
use Mad\Ai\MadAi;
use Mad\Ai\ProvenanceTracker;
use Mad\Ai\RenderToolRegistry;
use Mad\Ai\SseSink;
use Mad\Ai\UsageLog;
use Mad\Mcp\McpCurrentUser;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * AgentConsoleController — endpoint SSE do Mad Agent Command Center
 * (POST /agent-console/v1/chat). SEPARADO do EmbedChatController, mas reusa o
 * mesmo motor (AgentRunner/ConfirmCoordinator/ConversationStore/SseSink/MadAi).
 *
 * Diferenças do embed:
 *   - tools = SystemToolRegistry (operam o sistema) + RenderToolRegistry (visual);
 *     SEM tools de dados MCP.
 *   - resolveConfirm RE-CHECA admin e executa via SystemToolExecutor
 *     (backup→mutate→verify→rollback), nunca confiando no `approved` do front.
 *   - admin-only é imposto pelo AgentConsoleAdminMiddleware (rota) + re-check aqui.
 *
 * Conversa, pendências e auditoria ficam na conexão do {@see ChatStorage}, a
 * mesma do embed; o desfecho da aprovação sai em `confirm_result`.
 */
final class AgentConsoleController
{
    /** A pendência do cartão deste turno não foi guardada (CHAT_STORAGE_UNAVAILABLE). */
    private const STORAGE_SAVE_FAILED = 'Não consegui guardar este pedido de confirmação, então ele não pode ser confirmado. Nada foi alterado. Peça de novo em instantes; se o erro continuar, confira o banco da conexão ai.';

    /** A conversa não pôde ser lida no turno da aprovação (CHAT_STORAGE_UNAVAILABLE). */
    private const STORAGE_READ_FAILED = 'Não consegui ler o pedido de confirmação guardado nesta conversa. Nada foi alterado. Peça de novo em instantes; se o erro continuar, confira o banco da conexão ai.';

    public function __invoke(Request $request): StreamedResponse
    {
        $bearer     = trim((string) $request->bearerToken());
        $sessionKey = hash('sha256', $bearer !== '' ? $bearer : 'anon');

        $payload        = self::readPayload($request);
        $message        = trim((string) ($payload['message'] ?? ''));
        $confirm        = is_array($payload['confirm'] ?? null) ? $payload['confirm'] : null;
        $conversationId = trim((string) ($payload['conversationId'] ?? '')) ?: $sessionKey;

        $usageUserId      = McpCurrentUser::id();
        $login            = (string) (session('login') ?: '');
        $usageTokenId     = null;
        $usageTokenPrefix = null;
        $usageSystemSlug  = null;
        try {
            if ($bearer !== '') {
                $tok = \App\Models\Mcp\Token::where('token_hash', hash('sha256', $bearer))
                    ->where('active', '1')
                    ->first();
                if ($tok) {
                    $usageTokenId     = (int) $tok->id;
                    $usageTokenPrefix = (string) $tok->token_prefix;
                    $usageSystemSlug  = (string) $tok->app_slug;
                }
            }
        } catch (\Throwable) {
        }

        return new StreamedResponse(function () use (
            $sessionKey,
            $conversationId,
            $message,
            $confirm,
            $login,
            $usageUserId,
            $usageTokenId,
            $usageTokenPrefix,
            $usageSystemSlug
        ): void {
            $sink = new SseSink();
            $sink->open();

            try {
                MadAi::boot();

                $db = ChatStorage::connection();

                $store    = new ConversationStore($db);
                $confirms = new ConfirmCoordinator();
                $audit    = new ToolAuditStore($db);
                $registry = new SystemToolRegistry();
                $userId   = $usageUserId !== null ? (int) $usageUserId : 0;

                $state      = $store->load($conversationId, $userId);
                $confirms->seed($state['pending']);
                $messages   = $state['messages'];
                $transcript = $state['transcript'];

                // Aprovação/cancelamento de ação pendente: determinístico, sem modelo.
                if ($confirm !== null) {
                    self::resolveConfirm(
                        $confirm,
                        $confirms,
                        new SystemToolExecutor($registry, $audit),
                        $sink,
                        $store,
                        $conversationId,
                        $userId,
                        $login,
                        $messages,
                        $transcript,
                        $state['error'],
                    );

                    return;
                }

                if ($message === '') {
                    $sink->messageEnd();
                    $sink->done();

                    return;
                }

                // Cota (pre-call) — mesma política fail-open do embed.
                try {
                    (new \Mad\Usage\QuotaService())->assertWithinQuota(
                        $usageUserId,
                        array_map('intval', McpCurrentUser::groupIds()),
                        null,
                        $usageTokenId,
                        'agent_console'
                    );
                } catch (\Mad\Usage\QuotaExceededException $q) {
                    $sink->error('Limite de uso de IA atingido. Tente novamente mais tarde.');
                    $sink->done();

                    return;
                } catch (\Throwable $e) {
                    error_log('[mad-usage] quota check (fail-open): ' . $e->getMessage());
                }

                $tools = self::buildTools($registry, $sink, $confirms, $audit, $conversationId, $userId, $login);
                $system  = AgentConsolePromptAssembler::assemble($registry);
                $history = self::toMessages($messages);

                $logUsage = static fn (AgentResult $result) => UsageLog::record($result->usage, [
                    'userId'      => $usageUserId,
                    'tokenId'     => $usageTokenId,
                    'tokenPrefix' => $usageTokenPrefix,
                    'systemSlug'  => $usageSystemSlug,
                    'context'     => 'agent_console',
                    'provider'    => MadAi::provider(),
                    'model'       => $result->model ?: MadAi::model(), // o que respondeu; sem ele, o configurado (#577)
                    'requestId'   => $sessionKey,
                    'status'      => $result->status(),
                    'metadata'    => ['aborted' => $result->aborted],
                ], $db);
                $result    = (new AgentRunner($sink, $logUsage))->run($system, $history, $tools, $message);
                $finalText = $result->text;

                $logUsage($result);

                if ($result->usage !== null && ! $sink->aborted()) {
                    $sink->usage([
                        'prompt'      => $result->usage->inputTokens,
                        'completion'  => $result->usage->outputTokens,
                        'total'       => $result->usage->inputTokens + $result->usage->outputTokens,
                        'cached'      => $result->usage->cacheReadInputTokens,
                        'cache_write' => $result->usage->cacheWriteInputTokens,
                    ]);
                }

                $turnMsgs = [['role' => 'user', 'content' => $message]];
                if (trim($finalText) !== '') {
                    $turnMsgs[] = ['role' => 'assistant', 'content' => $finalText];
                }
                $turnTrans   = [['role' => 'user', 'text' => $message]];
                $turnTrans[] = ['role' => 'agent', 'items' => $sink->transcript()];

                $saved = $store->save(
                    $conversationId,
                    $userId,
                    array_merge($messages, $turnMsgs),
                    $confirms->all(),
                    null,
                    array_merge($transcript, $turnTrans),
                );

                // Cartão deste turno que não foi guardado: avisa já, em vez
                // de o Confirmar voltar "expirada" (fw#564).
                if (! $saved && array_diff_key($confirms->all(), $state['pending']) !== []) {
                    $sink->error(self::STORAGE_SAVE_FAILED, 'CHAT_STORAGE_UNAVAILABLE');
                    $sink->done();

                    return;
                }

                $sink->messageEnd();
                $sink->done();
            } catch (\Mad\Ai\MadAiException $e) {
                // Sem IA (sem Mad Coding Plan, franquia acabou, nada configurado):
                // a mensagem já é para o usuário — nunca o "erro genérico".
                error_log('[agent-console] ' . $e->codigo() . ': ' . $e->getMessage());
                if (! $sink->aborted()) {
                    $sink->error($e->getMessage(), $e->chatCode(), $e->resetAt());
                }
                $sink->done();
            } catch (\Throwable $e) {
                error_log('[agent-console] ' . $e->getMessage());
                if (! $sink->aborted()) {
                    $sink->error('Desculpe, ocorreu um erro ao processar sua solicitação.');
                }
                $sink->done();
            }
        }, 200, self::sseHeaders());
    }

    /**
     * Tools do loop: system tools (operam o sistema) + render tools (visual).
     *
     * @return array<int, \Laravel\Ai\Contracts\Tool>
     */
    private static function buildTools(
        SystemToolRegistry $registry,
        SseSink $sink,
        ConfirmCoordinator $confirms,
        ToolAuditStore $audit,
        string $conversationId,
        int $userId,
        string $login,
    ): array {
        $tools = $registry->systemTools($sink, $confirms, $audit, $conversationId, $userId, $login);

        $trace = new ProvenanceTracker();
        foreach (RenderToolRegistry::tools($sink, $confirms, $trace) as $renderTool) {
            $tools[] = $renderTool;
        }

        return $tools;
    }

    /**
     * Resolve uma confirmação: executa (aprovado) ou cancela. Determinístico, sem
     * modelo. RE-CHECA admin antes de qualquer mutação — nunca confiar no front.
     * Aprovada, o desfecho sai em `confirm_result` antes do message_end/error;
     * $storageFailed = a conversa não pôde ser lida (CHAT_STORAGE_UNAVAILABLE).
     *
     * @param array<string, mixed>                       $confirm
     * @param list<array{role: string, content: string}> $messages
     * @param list<array<string, mixed>>                 $transcript
     */
    private static function resolveConfirm(
        array $confirm,
        ConfirmCoordinator $confirms,
        SystemToolExecutor $executor,
        SseSink $sink,
        ConversationStore $store,
        string $conversationId,
        int $userId,
        string $login,
        array $messages,
        array $transcript,
        bool $storageFailed = false,
    ): void {
        $saveAll = static function () use (&$messages, &$transcript, $store, $confirms, $conversationId, $userId, $sink): void {
            $items = $sink->transcript();
            if ($items !== []) {
                $transcript[] = ['role' => 'agent', 'items' => $items];
            }
            $store->save($conversationId, $userId, $messages, $confirms->all(), null, $transcript);
        };

        $id       = (string) ($confirm['id'] ?? '');
        $approved = ($confirm['approved'] ?? false) === true;
        $values   = is_array($confirm['values'] ?? null) ? $confirm['values'] : [];

        $pending = $id !== '' ? $confirms->resolve($id) : null;

        if (! $approved) {
            $sink->textDelta('Ação cancelada. Nada foi alterado.');
            $messages[] = ['role' => 'assistant', 'content' => 'Ação cancelada pelo usuário.'];
            $saveAll();
            $sink->messageEnd();
            $sink->done();

            return;
        }

        // Re-gate admin: só o administrador do dono (login `admin` E grupo 1)
        // executa a ação. Defesa contra approved forjado.
        if (! \Mad\Security\OwnerAdmin::session()) {
            $sink->confirmResult($id, false, 'Você não tem permissão para executar esta ação (só administrador).');
            $sink->error('Você não tem permissão para executar esta ação (só administrador).');
            $saveAll();
            $sink->done();

            return;
        }

        if ($pending === null) {
            [$text, $code] = $storageFailed
                ? [self::STORAGE_READ_FAILED, 'CHAT_STORAGE_UNAVAILABLE']
                : ['Esta confirmação expirou ou não vale mais. Peça a ação de novo.', 'CONFIRM_EXPIRED'];
            $sink->confirmResult($id, false, $text);
            $sink->error($text, $code);
            $saveAll();
            $sink->done();

            return;
        }

        $tool = $pending['tool'];
        // So os campos que o cartao declarou editaveis (as system tools nao
        // declaram nenhum): qualquer outra chave em `values` RECUSA a acao —
        // nunca executa ignorando o que o cliente mandou.
        [$args, $rejected] = ConfirmCoordinator::applyEdits($pending['args'], $pending['editable'] ?? [], $values);
        if ($rejected !== []) {
            $text = 'Não consegui aplicar o que você mudou em: ' . implode(', ', $rejected) . '. Nada foi alterado.';
            $sink->confirmResult($id, false, $text);
            $sink->textDelta($text);
            $messages[] = ['role' => 'assistant', 'content' => 'Ação ' . $tool . ' NÃO executada: edição do cartão inválida em ' . implode(', ', $rejected) . '.'];
            $saveAll();
            $sink->messageEnd();
            $sink->done();

            return;
        }

        $outcome = $executor->execute($tool, $args, $sink, $id);

        if ($outcome->ok) {
            $sink->confirmResult($id, true);
            $sink->textDelta('Ação "' . $tool . '" executada com sucesso. ' . $outcome->message);
            $messages[] = ['role' => 'assistant', 'content' => 'Ação ' . $tool . ' executada: ' . $outcome->message];
        } else {
            $sink->confirmResult($id, false, 'Não foi possível executar a ação: ' . $outcome->message);
            $sink->textDelta('Não foi possível executar a ação: ' . $outcome->message);
            $messages[] = ['role' => 'assistant', 'content' => 'Falha ao executar ' . $tool . ': ' . $outcome->message];
        }

        $saveAll();
        $sink->messageEnd();
        $sink->done();
    }

    /**
     * @param list<array{role: string, content: string}> $stored
     * @return array<int, object>
     */
    private static function toMessages(array $stored): array
    {
        $out = [];
        foreach ($stored as $m) {
            $content = (string) ($m['content'] ?? '');
            if ($content === '') {
                continue;
            }
            $out[] = ((string) ($m['role'] ?? 'user')) === 'assistant'
                ? new AssistantMessage($content)
                : new UserMessage($content);
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function readPayload(Request $request): array
    {
        try {
            $json = $request->json()->all();
            if (is_array($json) && $json !== []) {
                return $json;
            }
        } catch (\Throwable) {
            // not JSON
        }

        return $request->all();
    }

    /** @return array<string, string> */
    private static function sseHeaders(): array
    {
        return [
            'Content-Type'      => 'text/event-stream; charset=utf-8',
            'Cache-Control'     => 'no-cache, no-transform',
            'Connection'        => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ];
    }
}
