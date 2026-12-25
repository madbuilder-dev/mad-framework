<?php

namespace Mad\Ai;

use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\ObjectSchema;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Tools\ToolNameResolver;
use Mad\Database\OpenTransactions;
use Mad\Database\UnclosedTransactionException;

/**
 * CodingPlanAgentRunner — o MESMO turno do AgentRunner, mas com o modelo
 * servido pelo Mad Coding Plan (MiniMax pela franquia do DONO) em vez do
 * laravel/ai com chave local.
 *
 * Arquitetura: o AGENT LOOP roda AQUI, no app do cliente — tools, system
 * prompt do manifest, histórico e render tools são os mesmos do modo
 * in-process. O MadBuilder entra só como API intermediária de LLM:
 *
 *   1. mint: POST {MAD_BUILDER_URL}/api/embed-llm/session (Bearer
 *      MAD_PROJECT_TOKEN) → embed JWT curto + endpoint do stream (Node).
 *      Cacheado por processo até perto do exp.
 *   2. por rodada: POST {stream} {messages, tools} (Bearer JWT) → SSE
 *      (text_delta / tool_use_start|delta / usage / error). O system viaja
 *      como mensagem role:system — o Node a converte no param `system`.
 *   3. cada tool_use é executado IN-PROCESS via $tool->handle() (o mesmo
 *      objeto Tool do AgentRunner: McpDataTool emite cards e aplica
 *      permissão/row-scope/confirm; render tools emitem blocos) e o
 *      resultado volta como tool_result na rodada seguinte.
 *
 * Fail-fast: mint/stream indisponível → sink->error (não cai em provider
 * local — este app não tem chave de IA).
 *
 * Modo proxy (viaProxy — MAD_AI_PROXY, app sem chave de IA e sem Coding
 * Plan): o MESMO loop, com o modelo servido pela chave da plataforma. Sem
 * mint: cada rodada vai para POST {MAD_BUILDER_URL}/api/app/ai/chat com o
 * MAD_PROJECT_TOKEN, mesmo corpo {messages, tools} e mesmos quadros SSE.
 * O corpo leva também `model` quando há um escolhido em Preferências › IA
 * (MadAi::proxyModel; a plataforma confere contra a lista dela), e o quadro
 * `usage` da plataforma nova traz o `model` que respondeu (fórum #577).
 * Plataforma antiga ignora o `model` do corpo e não manda o do usage.
 */
final class CodingPlanAgentRunner
{
    /** Fallback do teto de rodadas modelo↔tools por turno (config mad.ai.max_steps). */
    private const MAX_ROUNDS = 8;

    /** Teto efetivo: config do app (fluxos de construção de dashboard passam de 8). */
    private static function maxRounds(): int
    {
        return max(2, (int) (config('mad.ai.max_steps') ?: self::MAX_ROUNDS));
    }

    // ── Guards do harness (portados do agent loop do MadBuilder) ────────────

    /**
     * "Anunciou e parou": texto termina prometendo trabalho ("vou buscar…")
     * mas o turno veio SEM tool call — padrão de modelo fraco visto em
     * produção (MiniMax/GLM). Casa no FINAL do texto (últimos ~280 chars).
     */
    private const CONTINUE_INTENT_RE =
        '/\b(let me|let\'?s|i\'?ll|i will|i need to|now i|going to|deixa eu|vou|agora vou|pr[óo]ximo passo)\b/iu';

    /**
     * "em seguida", "next" e "preciso" sozinhos não anunciam trabalho: em
     * ranking são conectivo de lista. Soltos no regex de cima, a resposta
     * "…vendedor 3 com 71,6%. Em seguida: vendedor 5 (65,5%)…" levava o nudge
     * de narração e o modelo escrevia ao usuário "Você tem razão — vou
     * executar agora a comparação…" e rodava uma consulta que ninguém pediu
     * (Copilot de um CRM, 04/10/2026). Só contam com AÇÃO na primeira pessoa
     * logo depois ("em seguida vou montar…", "next, I'll…", "preciso
     * consultar…") ou quando o texto acaba em ":" (anúncio pendurado).
     */
    private const WEAK_INTENT_RE = '/(?<!\p{L})(?:em seguida|next|preciso)(?!\p{L})/iu';

    private const FIRST_PERSON_ACTION =
        '(?:vou|vamos|irei|iremos|eu|preciso|devo|tenho que|posso|deixa eu|i|i\'?ll|i will|we\'?ll|we will|let me|let\'?s|'
        . '\p{L}{2,}(?:arei|erei|irei|aremos|eremos|iremos)|'
        . 'busco|consulto|monto|crio|gero|calculo|verifico|confiro|mostro|exibo|listo|fa[çc]o|analiso|comparo|'
        . 'preparo|executo|chamo|rodo|trago|ajusto|filtro|cruzo|somo)';

    private const WEAK_INTENT_ACTION_RE =
        '/(?<!\p{L})(?:em seguida|next)\s*,?\s+(?:[\p{L}\p{N}_-]+\s+){0,2}?' . self::FIRST_PERSON_ACTION . '(?!\p{L})'
        // "preciso" + infinitivo, fora do impessoal ("é preciso revisar")
        . '|(?<!\p{L})(?<!é )(?<!e )(?<!foi )(?<!era )(?<!ser )(?<!será )(?<!seria )(?<!fosse )'
        . 'preciso\s+(?:\p{L}+\s+)?\p{L}{2,}(?:ar|er|ir|or)(?:-(?:lo|la|los|las))?(?!\p{L})/iu';

    /**
     * "ainda"/"falta" só anunciam trabalho seguidos (em até duas palavras) de
     * verbo de ação: "falta criar o widget", "ainda vou ajustar". Soltos no
     * regex de cima casavam relato — "vale conferir se o serviço ainda não
     * foi lançado", "parada por falta de peça" — e o nudge de narração fazia
     * o modelo escrever ao usuário "Você está certo — fechei o turno errado".
     * Espelho do PENDING_REMAINDER_RE do agente do Studio (pendingWorkGuard).
     */
    private const PENDING_REMAINDER_RE =
        '/(?<!\p{L})(?:ainda|falta(?:m|ria|riam)?)\s+(?:(?!n[ãa]o(?!\p{L}))[\p{L}\p{N}_-]+\s+){0,2}'
        . '(?:vou|vamos|irei|preciso|tenho que|'
        . '(?!(?:similar|particular|popular|regular|singular|familiar|auxiliar|lugar|mulher|prazer|par|mar|bar)(?!\p{L}))\p{L}{2,}(?:ar|er|ir)(?:-(?:lo|la|los|las))?|'
        . '\p{L}{2,}(?:arei|erei|irei|aremos|eremos|iremos))(?!\p{L})/iu';

    /**
     * Bail seco no ÚLTIMO parágrafo ("não consigo continuar", "parando por
     * aqui", "vou verificar depois") — uma tentativa de desbloqueio antes de
     * aceitar o fim. Subconjunto do bailDetector do mad-agent.
     */
    private const BAIL_RES = [
        '/^(?:n[ãa]o (?:consigo|[ée] poss[íi]vel|foi poss[íi]vel)|i (?:can(?:\'?t|not)|am unable to)) (?:prosseguir|continuar|avan[çc]ar|completar|concluir|resolver|proceed|continue|complete|fix)\b/iu',
        '/^(?:desisto|desisti|vou desistir|giving up|a tarefa n[ãa]o [ée] acion[áa]vel)\b/iu',
        '/^(?:parando por aqui|paro por aqui|parei por aqui|stopping here)(?:\.|,|;|$| )/iu',
        '/^(?:vou|irei) (?:verificar|checar|conferir|olhar|voltar|retomar|tentar)(?: \S+){0,4} (?:mais tarde|depois|em breve|later)\b/iu',
    ];

    // Os nudges NUNCA mandam "emitir show_* com o que você tem": em modelo
    // fraco isso virava bloco com dado INVENTADO (OS, clientes e técnicos que
    // não existem) ao lado do resultado real. O caminho é sempre consultar.
    private const NUDGE_NARRATED =
        'Você descreveu os próximos passos mas NÃO emitiu nenhuma tool call neste turno. NÃO narre — AJA: chame AGORA as tools de consulta (db_schema, preview_widget ou a tool de dados) para executar o que você anunciou. Só responda em texto puro quando a resposta estiver REALMENTE completa.';

    private const NUDGE_NARRATED_2 =
        'ÚLTIMA CHANCE — você narrou de novo em vez de executar. Responda SOMENTE com as tool calls de consulta, NENHUM texto. Se terminar sem tool calls, o turno encerra com a promessa não cumprida visível ao usuário.';

    private const NUDGE_EMPTY =
        'Você processou os tool_results mas não retornou texto nem novas tool calls. Responda AGORA ao pedido do usuário em 1-3 frases usando SOMENTE os valores que as consultas devolveram (sem inventar nada); se ainda falta dado, consulte-o antes.';

    private const NUDGE_BAIL =
        'Não desista nem adie: se algo bloqueou, diga CONCRETAMENTE o que falta e responda o que JÁ dá com os dados consultados — ou faça a consulta que falta (db_schema/preview_widget). Nunca preencha com dado inventado. Adiar sem entregar não é uma opção.';

    private const NUDGE_STUCK =
        'Você está repetindo a MESMA tool com os MESMOS argumentos. Pare de chamar tools e responda ao usuário com o que já tem; se o dado veio vazio, diga isso claramente.';

    private const NUDGE_LEAK =
        'Sua última resposta continha uma chamada de ferramenta escrita como TEXTO (sintaxe XML interna ou os argumentos crus) — isso não executa nada. Emita a tool call NATIVAMENTE (bloco tool_use), nunca como texto.';

    /**
     * Visível quando o turno acaba numa rodada cuja chamada veio como texto
     * (cortada da tela) e o modelo não a refez: a resposta ficou pela metade.
     */
    private const LEAK_GAVE_UP = 'Não consegui terminar a resposta. Pergunte de novo.';

    /**
     * Rodada "fantasma": o provedor cobrou saída que não chegou em bloco
     * nenhum. Medido no MiniMax-M3 (28/09/2026, lab do Copilot): depois de um
     * resultado de tool o modelo escreve o anúncio ("Agora listo as OS
     * atrasadas:") e gera a chamada da próxima tool (~300 tokens), mas a
     * resposta volta com `stop_reason: end_turn`, SÓ o bloco de texto e
     * `output_tokens` ~10× o texto — a chamada foi descartada pelo provedor.
     * Sem tool_use, o loop tratava como fim legítimo: turno mudo.
     */
    private const NUDGE_DROPPED =
        'Sua última resposta chegou incompleta: o que você gerou depois do texto (a chamada de ferramenta) se perdeu no caminho e NADA foi executado. Emita AGORA essa chamada como tool call nativa, sem repetir o texto que o usuário já viu. Se não precisava de ferramenta, responda ao usuário com o resultado usando só os dados já consultados.';

    /** Mensagem visível quando nem as novas tentativas trazem a chamada perdida. */
    private const DROPPED_GAVE_UP =
        'A resposta do modelo chegou incompleta e não consegui concluir esta consulta. Tente perguntar de novo.';

    /** Sem sessão e sem motivo conhecido (rede, resposta sem `code`). */
    private const MINT_UNAVAILABLE = 'Mad Coding Plan indisponível (falha ao autenticar no builder).';

    private const NOT_LINKED = 'Chat IA sem vínculo com o MadBuilder (MAD_BUILDER_URL / MAD_PROJECT_TOKEN ausentes no .env do app).';

    /**
     * Saída não entregue a partir da qual a rodada é fantasma. Uma chamada de
     * tool perdida custa 200–450 tokens; o texto que chega é estimado com
     * folga (2 caracteres por token — português/inglês ficam em ~3,3), então
     * resposta legítima nunca sobra acima disto (medido: sobra ≤ 0).
     */
    private const DROPPED_MIN_TOKENS = 64;

    /** Novas tentativas por turno depois de uma rodada fantasma. */
    private const MAX_DROPPED_RETRIES = 2;

    /** Resultado de tool no contexto do modelo (o card do front mostra o cheio). */
    private const MAX_TOOL_RESULT_CHARS = 40000;

    /** @var array{token: string, endpoint: string, exp: int}|null cache por worker */
    private static ?array $session = null;

    /** Modelo pela plataforma (POST /api/app/ai/chat) em vez do Coding Plan. */
    private bool $proxy = false;

    /** Proxy: modelo pedido à plataforma (null = o padrão dela). */
    private ?string $requestModel = null;

    /** Proxy: modelo que respondeu, do quadro usage da plataforma (null = não informado). */
    private ?string $answeredModel = null;

    /** Filtro de troca de alfabeto do turno (null = o usuário trouxe chinês/japonês/coreano). */
    private ?ScriptDrift $drift = null;

    /**
     * @param (\Closure(string $endpoint, string $token, string $body, \Closure(string): bool $feed): array{0: bool, 1: int, 2: string})|null $stream
     *        transporte da rodada (testes); null = cURL no stream do builder.
     *        Recebe os bytes do SSE por $feed (false = parar) e devolve [ok, status HTTP, erro].
     */
    public function __construct(private SseSink $sink, private ?\Closure $stream = null)
    {
    }

    /**
     * Runner do modo proxy (MAD_AI_PROXY): mesmo loop, mesmo contrato do
     * stream; só a sessão (token do projeto, sem mint) e os textos de falha
     * mudam.
     */
    public static function viaProxy(SseSink $sink, ?\Closure $stream = null): self
    {
        $runner        = new self($sink, $stream);
        $runner->proxy = true;

        return $runner;
    }

    /**
     * @param array<int, object> $history mensagens laravel/ai (UserMessage/AssistantMessage)
     * @param array<int, Tool>   $tools
     * @param string             $context contexto volátil do turno (data de hoje/fuso —
     *                                    SystemPromptAssembler::runtimeContext) — vai
     *                                    junto com a mensagem do usuário, não no system
     */
    public function run(string $system, array $history, array $tools, string $userMessage, string $context = ''): AgentResult
    {
        if ($this->proxy) {
            AiCallCost::reset(); // custo do turno = soma das rodadas a partir daqui
            $this->requestModel  = MadAi::proxyModel();
            $this->answeredModel = null;
        }
        $refusal     = null;
        $refusalBody = [];
        $sess        = $this->proxy ? self::proxySession($refusal) : self::mintSession($refusal, $refusalBody);
        if ($sess === null) {
            $this->fail($refusal ?? self::MINT_UNAVAILABLE, $refusalBody);

            return new AgentResult('', null, false);
        }

        $byName = [];
        $defs   = [];
        foreach ($tools as $tool) {
            $name          = ToolNameResolver::resolve($tool);
            $byName[$name] = $tool;

            $schema      = $tool->schema(new JsonSchemaTypeFactory());
            $inputSchema = ['type' => 'object', 'properties' => (object) []];
            if (filled($schema)) {
                $schemaArray = (new ObjectSchema($schema))->toSchema();
                $inputSchema['properties'] = (object) ($schemaArray['properties'] ?? []);
                $inputSchema['required']   = $schemaArray['required'] ?? [];
            }
            $defs[] = ['name' => $name, 'description' => (string) $tool->description(), 'input_schema' => $inputSchema];
        }

        $messages = self::buildMessages($system, $history, $userMessage, $context);

        // Chinês/japonês/coreano no meio de uma resposta que o usuário não pediu
        // nesse idioma sai do texto (tela, transcript e histórico).
        $userText = $userMessage;
        foreach ($history as $m) {
            if (! $m instanceof \Laravel\Ai\Messages\AssistantMessage) {
                $userText .= "\n" . (string) ($m->content ?? '');
            }
        }
        $this->drift = ScriptDrift::userBroughtCjk($userText) ? null : new ScriptDrift();

        $finalText = '';
        // Soma das rodadas; vira TextUsage (readonly no laravel/ai 1.0) no fim.
        $usage     = ['in' => 0, 'out' => 0, 'cache_read' => 0, 'cache_write' => 0];
        $aborted   = false;

        // Estado dos guards (um turno): nudges são one-shot/escalonados pra
        // nunca virarem loop de nudge (lição do mad-agent).
        $narrationNudges = 0;
        $emptyNudged     = false;
        $bailNudged      = false;
        $leakNudged      = false;
        $stuckNudged     = false;
        $droppedRetries  = 0;
        $lastSignature   = '';

        $maxRounds = self::maxRounds();
        for ($round = 0; $round < $maxRounds; $round++) {
            $leaked = false;
            $turn = $this->streamRound($sess, $messages, $defs, $usage, $aborted, $leaked);
            if ($turn === null) {
                // erro já emitido no sink; as rodadas anteriores já foram cobradas
                $spent = self::total($usage);

                return new AgentResult($finalText, $spent, $aborted, $this->answeredModel, partial: $spent !== null);
            }
            [$text, $uses, $dropped] = $turn;
            $finalText .= $text;

            $content = [];
            if (trim($text) !== '') {
                $content[] = ['type' => 'text', 'text' => $text];
            }
            foreach ($uses as $u) {
                // input vazio TEM que serializar como {} (dict), nunca [] —
                // o wire anthropic (MiniMax incluso) rejeita lista com 400.
                $content[] = [
                    'type'  => 'tool_use',
                    'id'    => $u['id'],
                    'name'  => $u['name'],
                    'input' => $u['input'] === [] ? (object) [] : $u['input'],
                ];
            }
            if ($content !== []) {
                $messages[] = ['role' => 'assistant', 'content' => $content];
            }

            if ($aborted) {
                break;
            }

            if ($uses === []) {
                // Turno sem ação — decide entre fim legítimo e falha nudgeável.
                // Sem tools (resumo depois da escrita aprovada) não há o que
                // cobrar: o texto é a resposta.
                $nudge = null;
                if ($defs === []) {
                    // fim legítimo
                } elseif ($leaked && ! $leakNudged) {
                    $leakNudged = true;
                    $nudge = self::NUDGE_LEAK;
                } elseif ($dropped > 0 && $droppedRetries < self::MAX_DROPPED_RETRIES) {
                    // O provedor cobrou uma chamada que não entregou: não é fim
                    // de turno, é transmissão perdida — pede de novo, com o
                    // motivo certo (o texto do anúncio já está no histórico).
                    $droppedRetries++;
                    $nudge = self::NUDGE_DROPPED;
                } elseif (trim($text) === '' && ! $emptyNudged && $round > 0) {
                    $emptyNudged = true;
                    $nudge = self::NUDGE_EMPTY;
                } elseif (trim($text) !== '' && self::matchesBail($text) && ! $bailNudged) {
                    $bailNudged = true;
                    $nudge = self::NUDGE_BAIL;
                } elseif (
                    trim($text) !== ''
                    && $narrationNudges < 2
                    && self::announcesPendingWork($text)
                ) {
                    $nudge = $narrationNudges === 0 ? self::NUDGE_NARRATED : self::NUDGE_NARRATED_2;
                    $narrationNudges++;
                }

                if ($nudge !== null && $round < $maxRounds - 1) {
                    \error_log('[coding-plan] guard nudge r' . $round . ($dropped > 0 ? " ({$dropped} tokens não entregues)" : '') . ': ' . mb_substr($nudge, 0, 60));
                    $messages[] = ['role' => 'user', 'content' => [['type' => 'text', 'text' => $nudge]]];
                    continue;
                }
                if ($dropped > 0) {
                    // Nem as novas tentativas trouxeram a chamada: o turno
                    // acaba, mas nunca calado (o usuário ficava olhando o
                    // anúncio "agora listo…" sem saber que parou).
                    \error_log('[coding-plan] rodada sem entrega, tentativas esgotadas r' . $round . " ({$dropped} tokens)");
                    $this->sink->error(self::DROPPED_GAVE_UP);
                } elseif ($leaked) {
                    // A chamada escrita como texto saiu da tela e o modelo não
                    // a refez: a frase ficou cortada. Diz isso em vez de deixar
                    // a frase pela metade como se fosse a resposta.
                    \error_log('[coding-plan] chamada de tool em texto, sem nova tentativa r' . $round);
                    $this->sink->error(self::LEAK_GAVE_UP);
                }
                break; // fim legítimo (ou nudges esgotados)
            }

            // Stuck-loop: mesma(s) tool(s) com os MESMOS args da rodada anterior.
            $signature = json_encode(array_map(fn ($u) => [$u['name'], $u['input']], $uses));
            if ($signature === $lastSignature && ! $stuckNudged && $round < $maxRounds - 1) {
                $stuckNudged = true;
                // Executa mesmo assim (resultados vão pro contexto) mas avisa.
                \error_log('[coding-plan] guard stuck-loop r' . $round);
            }
            $repeated = $signature === $lastSignature;
            $lastSignature = $signature;

            // ask_user encerra o turno por contrato: pergunta + chips já
            // emitidos; rodada extra só queimaria tokens (e o guard de turno
            // vazio acusaria falso-positivo).
            $askedUser = array_filter($uses, fn ($u) => $u['name'] === 'ask_user') !== [];

            // Executa cada tool IN-PROCESS. Os cards/blocos saem pelo próprio
            // handle() (McpDataTool→McpToolCaller->invoke(sink) / RenderTool).
            $results = [];
            foreach ($uses as $u) {
                $tool = $byName[$u['name']] ?? null;
                if ($tool === null) {
                    $out = 'Tool desconhecida: ' . $u['name'];
                } else {
                    try {
                        $out = OpenTransactions::guard(fn (): string => (string) $tool->handle(new \Laravel\Ai\Tools\Request($u['input'])));
                    } catch (UnclosedTransactionException $e) {
                        throw $e; // a conversa para: a próxima gravação se perderia
                    } catch (\Throwable $e) {
                        \error_log('[coding-plan] tool ' . $u['name'] . ': ' . $e->getMessage());
                        $out = json_encode(['error' => ToolFailure::text($e, logged: true)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                }
                if (mb_strlen($out) > self::MAX_TOOL_RESULT_CHARS) {
                    $out = mb_substr($out, 0, self::MAX_TOOL_RESULT_CHARS) . '…(truncado)';
                }
                $results[] = ['type' => 'tool_result', 'tool_use_id' => $u['id'], 'content' => $out];
            }
            if ($repeated && $stuckNudged) {
                $results[] = ['type' => 'text', 'text' => self::NUDGE_STUCK];
            }
            $messages[] = ['role' => 'user', 'content' => $results];

            if ($askedUser) {
                break; // pergunta + chips no ar; a resposta chega como turno novo
            }
        }

        if ($this->drift !== null && $this->drift->removed() > 0) {
            \error_log('[coding-plan] troca de alfabeto: ' . $this->drift->removed() . ' trecho(s) CJK removido(s) da resposta (ex.: ' . $this->drift->sample() . ')');
        }

        return new AgentResult($finalText, self::total($usage), $aborted, $this->answeredModel);
    }

    /**
     * Soma das rodadas; null = o stream não informou consumo.
     *
     * @param array{in: int, out: int, cache_read: int, cache_write: int} $usage
     */
    private static function total(array $usage): ?TextUsage
    {
        if ($usage['in'] <= 0 && $usage['out'] <= 0) {
            return null;
        }

        // Nomeados: o construtor do TextUsage poe cache READ antes do WRITE.
        return new TextUsage(
            inputTokens: $usage['in'],
            outputTokens: $usage['out'],
            cacheReadInputTokens: $usage['cache_read'],
            cacheWriteInputTokens: $usage['cache_write'],
        );
    }

    /**
     * Mensagens do turno no wire anthropic. O system vai como mensagem
     * role:system — o Node do builder a converte no param `system` (com prompt
     * caching). O contexto volátil (data de hoje) entra como um bloco de texto
     * ANTES da pergunta, na mensagem do usuário: o histórico persistido guarda
     * só a pergunta, e o prefixo cacheado (system) não muda a cada minuto.
     *
     * @param array<int, object> $history
     * @return list<array<string, mixed>>
     */
    public static function buildMessages(string $system, array $history, string $userMessage, string $context = ''): array
    {
        $messages = [];
        if (trim($system) !== '') {
            $messages[] = ['role' => 'system', 'content' => [['type' => 'text', 'text' => $system]]];
        }
        foreach ($history as $m) {
            $role = $m instanceof \Laravel\Ai\Messages\AssistantMessage ? 'assistant' : 'user';
            $text = (string) ($m->content ?? '');
            if ($text !== '') {
                $messages[] = ['role' => $role, 'content' => [['type' => 'text', 'text' => $text]]];
            }
        }

        $turn = [];
        if (trim($context) !== '') {
            $turn[] = ['type' => 'text', 'text' => $context];
        }
        $turn[]     = ['type' => 'text', 'text' => $userMessage];
        $messages[] = ['role' => 'user', 'content' => $turn];

        return $messages;
    }

    /** O fim do texto (~280 chars) promete trabalho que não veio? */
    public static function announcesPendingWork(string $text): bool
    {
        $tail = mb_substr($text, -280);

        return preg_match(self::CONTINUE_INTENT_RE, $tail) === 1
            || preg_match(self::PENDING_REMAINDER_RE, $tail) === 1
            || preg_match(self::WEAK_INTENT_ACTION_RE, $tail) === 1
            || (str_ends_with(rtrim($tail), ':') && preg_match(self::WEAK_INTENT_RE, $tail) === 1);
    }

    /** Último parágrafo não-vazio casa algum padrão de bail? */
    private static function matchesBail(string $text): bool
    {
        $paras = array_values(array_filter(array_map('trim', preg_split('/\n{2,}|\n/', $text))));
        $last  = $paras !== [] ? end($paras) : '';
        if ($last === '') {
            return false;
        }
        foreach (self::BAIL_RES as $re) {
            if (preg_match($re, $last) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tokens de saída que o provedor cobrou numa rodada e não entregou em bloco
     * nenhum (0 = nada perdido). O entregue é estimado com folga (2 caracteres
     * por token) e a sobra só conta quando passa de DROPPED_MIN_TOKENS E é a
     * maior parte da saída — resposta longa com tabela/emoji nunca dispara.
     * Sem `completion_tokens` na rodada (stream antigo), não há como medir: 0.
     */
    public static function undeliveredTokens(?int $completionTokens, int $deliveredChars): int
    {
        if ($completionTokens === null || $completionTokens <= 0) {
            return 0;
        }
        $delivered = (int) ceil(max(0, $deliveredChars) / 2);
        $lost      = $completionTokens - $delivered;

        return $lost >= self::DROPPED_MIN_TOKENS && $completionTokens >= 2 * $delivered ? $lost : 0;
    }

    /**
     * Uma rodada modelo→stream. Emite text_delta no sink ao vivo; devolve
     * [textoAgregado, tool_uses[{id,name,input}], tokensNãoEntregues] ou null
     * em erro (já sinalizado).
     *
     * @param array{token: string, endpoint: string, exp: int} $sess
     * @param list<array<string, mixed>> $messages
     * @param list<array<string, mixed>> $defs
     * @return array{0: string, 1: list<array{id: string, name: string, input: array<string, mixed>}>, 2: int}|null
     */
    private function streamRound(array $sess, array $messages, array $defs, array &$usage, bool &$aborted, bool &$leaked): ?array
    {
        $body = json_encode(
            ['messages' => $messages]
                + ($defs !== [] ? ['tools' => $defs] : [])
                + ($this->requestModel !== null ? ['model' => $this->requestModel] : []),
            JSON_UNESCAPED_UNICODE
        );

        $text    = '';
        $pending = [];   // id => {id, name, json}
        $order   = [];   // ordem de chegada dos tool_use
        $failed  = null;
        $failedData = []; // frame de erro da plataforma: code/reset_at seguem até o iframe
        $buffer  = '';
        $raw     = ''; // começo da resposta crua: corpo JSON de uma recusa (4xx)
        $sink    = $this->sink;

        // Chamada de tool escrita como texto (XML do MiniMax, nome + argumentos
        // ou argumentos crus `…|Próximos passos]]}`): do primeiro sinal em
        // diante nada vai à tela nem ao histórico; a cauda que pode ser começo
        // de marcador fica retida até o próximo delta (marcador partido).
        $scrub = new ToolCallLeakScrubber(array_column($defs, 'name'));
        $drift = $this->drift;

        // Contabilidade da rodada: saída cobrada × saída que chegou em bloco
        // (texto limpo, JSON de tool, raciocínio). Raciocínio cifrado não tem
        // tamanho — sem ele não dá para medir, então a rodada não é julgada.
        $roundOut       = null;
        $deliveredChars = 0;
        $unmeasurable   = false;

        $onFrame = function (array $ev) use (&$text, &$pending, &$order, &$failed, &$failedData, &$usage, $sink, &$aborted, &$leaked, $scrub, $drift, &$roundOut, &$deliveredChars, &$unmeasurable): void {
            $type = (string) ($ev['type'] ?? '');
            $d    = (array) ($ev['data'] ?? []);
            if ($type === 'text_delta') {
                $raw             = (string) ($d['text'] ?? '');
                $deliveredChars += mb_strlen($raw); // o vazado também chegou: não é saída perdida
                $delta           = $scrub->push($raw);
                if ($scrub->leaked() && ! $leaked) {
                    $leaked = true;
                    \error_log('[coding-plan] tool call escrita como texto — stream cortado');
                }
                if ($drift !== null) {
                    $delta = $drift->push($delta);
                }
                if ($delta !== '') {
                    $text .= $delta; // histórico fica com o texto LIMPO (pós-scrub)
                    $sink->textDelta($delta);
                }
            } elseif ($type === 'tool_use_start') {
                $id           = (string) ($d['id'] ?? '');
                $pending[$id] = ['id' => $id, 'name' => (string) ($d['name'] ?? ''), 'json' => ''];
                $order[]      = $id;
            } elseif ($type === 'tool_use_delta') {
                $id = (string) ($d['id'] ?? '');
                if (isset($pending[$id])) {
                    $pending[$id]['json'] .= (string) ($d['input_json'] ?? '');
                    $deliveredChars       += strlen((string) ($d['input_json'] ?? ''));
                }
            } elseif ($type === 'thinking_block') {
                if (! empty($d['redacted'])) {
                    $unmeasurable = true;
                } else {
                    $deliveredChars += mb_strlen((string) ($d['thinking'] ?? ''));
                }
            } elseif ($type === 'usage') {
                // Raciocínio cobrado sem bloco no stream (o proxy da plataforma
                // repassa o usage cru do OpenRouter) não é saída perdida.
                $roundOut                      = ($roundOut ?? 0) + max(0, (int) ($d['completion_tokens'] ?? 0) - (int) ($d['completion_tokens_details']['reasoning_tokens'] ?? 0));
                // `prompt_tokens` do agente ja inclui o cache (mesma semantica do TextUsage).
                $usage['in']          += (int) ($d['prompt_tokens'] ?? 0);
                $usage['out']         += (int) ($d['completion_tokens'] ?? 0);
                $usage['cache_read']  += (int) ($d['cache_read_input_tokens'] ?? $d['prompt_tokens_details']['cached_tokens'] ?? 0);
                $usage['cache_write'] += (int) ($d['cache_creation_input_tokens'] ?? 0);
                // Proxy: o usage do OpenRouter traz o custo cobrado (US$). Sem
                // isto o Consumo de IA gravava o turno sem custo (fw#577).
                if ($this->proxy && is_numeric($d['cost'] ?? null)) {
                    AiCallCost::add((float) $d['cost']);
                }
                // Proxy: a plataforma diz qual modelo respondeu (o Consumo de IA
                // grava este, não o configurado). O Coding Plan segue como era.
                if ($this->proxy && is_string($d['model'] ?? null) && trim($d['model']) !== '') {
                    $this->answeredModel = trim($d['model']);
                }
            } elseif ($type === 'error') {
                $failed     = (string) ($d['message'] ?? 'Erro no modelo de IA.');
                $failedData = $d;
            }
            if ($sink->aborted()) {
                $aborted = true;
            }
        };

        $feed = function (string $chunk) use (&$buffer, &$raw, $onFrame, &$aborted): bool {
            if (strlen($raw) < 4096) {
                $raw .= $chunk;
            }
            $buffer .= $chunk;
            while (($pos = strpos($buffer, "\n")) !== false) {
                $line   = rtrim(substr($buffer, 0, $pos), "\r");
                $buffer = substr($buffer, $pos + 1);
                if (! str_starts_with($line, 'data: ') || $line === 'data: [DONE]') {
                    continue;
                }
                $ev = json_decode(substr($line, 6), true);
                if (is_array($ev)) {
                    $onFrame($ev);
                }
            }

            return ! $aborted; // false = aborta o transporte (cliente saiu)
        };

        [$okCurl, $status, $err] = $this->stream !== null
            ? ($this->stream)($sess['endpoint'], $sess['token'], (string) $body, $feed)
            : self::curlStream($sess['endpoint'], $sess['token'], (string) $body, $feed);

        if ($aborted) {
            return [$text, [], 0];
        }
        if ($failed !== null) {
            $this->fail($failed, $failedData);

            return null;
        }
        // Recusa em JSON (4xx do /api/app/ai/chat ou do Node): o `code` segue.
        $refusalBody = [];
        if ($okCurl !== false && $status >= 400) {
            $decoded     = json_decode($raw, true);
            $refusalBody = is_array($decoded) ? $decoded : [];
        }
        if (($okCurl === false || $status >= 400) && $this->proxy) {
            \error_log('[embed-proxy] HTTP ' . $status . ($err !== '' ? " ({$err})" : '') . ': ' . mb_substr($raw, 0, 200));
            $this->fail(self::proxyFailure($status, $raw, $err), $refusalBody);

            return null;
        }
        if ($okCurl === false || $status >= 400) {
            self::$session = null; // JWT pode ter expirado — próximo turno re-minta
            $this->fail($status === 401
                ? 'Sessão do Mad Coding Plan expirou — tente novamente.'
                : ('Stream do Mad Coding Plan falhou' . ($err !== '' ? " ({$err})" : " (HTTP {$status})") . '.'), $refusalBody);

            return null;
        }

        // Fim da rodada: a cauda retida sai, a não ser que seja a chamada
        // escrita como texto (`…os|Próximos passos]]}`).
        $tail = $scrub->flush();
        if ($scrub->leaked() && ! $leaked) {
            $leaked = true;
            \error_log('[coding-plan] tool call escrita como texto no fim da rodada — cortada');
        }
        if ($drift !== null) {
            $tail = $drift->push($tail);
        }
        if ($tail !== '') {
            $text .= $tail;
            $sink->textDelta($tail);
        }

        $uses = [];
        foreach ($order as $id) {
            $u = $pending[$id];
            if ($u['id'] === '' || $u['name'] === '') {
                continue;
            }
            $input  = json_decode($u['json'] !== '' ? $u['json'] : '{}', true);
            $uses[] = ['id' => $u['id'], 'name' => $u['name'], 'input' => is_array($input) ? $input : []];
        }

        // Só rodada SEM tool importa: com tool o loop segue de qualquer jeito.
        $dropped = $uses === [] && ! $unmeasurable ? self::undeliveredTokens($roundOut, $deliveredChars) : 0;

        return [$text, $uses, $dropped];
    }

    /**
     * Erro do turno com o motivo da plataforma, quando ela deu um: `code` e
     * `reset_at` do corpo da recusa (ou do frame de erro) vão no frame para o
     * chat embutido escolher a mensagem do usuário final sem ler o texto.
     *
     * @param array<string, mixed> $body
     */
    private function fail(string $message, array $body = []): void
    {
        $code    = $body['code'] ?? null;
        $resetAt = $body['reset_at'] ?? null;
        $this->sink->error(
            $message,
            is_string($code) && $code !== '' ? $code : null,
            is_string($resetAt) && $resetAt !== '' ? $resetAt : null,
        );
    }

    /**
     * Texto para o usuário quando a plataforma recusa a sessão: um por `code`
     * da resposta (403 do /api/embed-llm/session). Código desconhecido cai na
     * falha genérica com o status HTTP.
     *
     * @param array<string, mixed> $body
     */
    public static function refusalMessage(int $status, array $body): string
    {
        return self::knownRefusal($status, $body)
            ?? 'Mad Coding Plan indisponível (o MadBuilder recusou: HTTP ' . $status . ').';
    }

    /**
     * Texto de uma recusa da plataforma com motivo conhecido (`code` da
     * resposta ou 401); null quando não há motivo para contar.
     *
     * @param array<string, mixed> $body
     */
    private static function knownRefusal(int $status, array $body): ?string
    {
        $code = (string) ($body['code'] ?? '');

        switch ($code) {
            case 'EMBED_CHAT_DISABLED':
                return 'O Chat IA está desligado neste projeto. Quem desenvolve o app liga em Propriedades do projeto › Modelos de IA, no MadBuilder.';
            case 'CODING_PLAN_QUOTA_REACHED':
                $when = self::localDateTime($body['reset_at'] ?? null);

                return 'A franquia semanal do Mad Coding Plan acabou. O Chat IA volta a responder '
                    . ($when !== '' ? "em {$when}." : 'na próxima semana.');
            case 'CODING_PLAN_TRIAL_EXHAUSTED':
                return 'A franquia de teste do Mad Coding Plan acabou. Para continuar usando o Chat IA, é preciso assinar o Mad Coding Plan.';
            case 'CODING_PLAN_REQUIRED':
                return 'O Chat IA deste projeto usa o Mad Coding Plan, e a assinatura não está ativa.';
            case 'PLAN_UPGRADE_REQUIRED':
                return 'O plano do MadBuilder de quem desenvolve o app não inclui o Chat IA embutido.';
            case 'PLAN_LIMIT_REACHED':
                return 'O Chat IA atingiu o limite do plano do MadBuilder de quem desenvolve o app.';
        }

        if ($status === 401) {
            return 'O MadBuilder não reconheceu este app (token do projeto inválido ou revogado). Publique o projeto de novo.';
        }

        return null;
    }

    /**
     * Texto para o usuário quando a rodada do modo proxy falha: a recusa da
     * plataforma (chat desligado no projeto, plano sem o Chat IA, token
     * revogado), o `error` que ela mandou ou a falha de rede.
     */
    private static function proxyFailure(int $status, string $raw, string $err): string
    {
        if ($status < 400) {
            return 'O Chat IA não conseguiu falar com o MadBuilder' . ($err !== '' ? " ({$err})" : '') . '. Tente de novo.';
        }
        $body = json_decode($raw, true);
        $body = is_array($body) ? $body : [];

        return self::knownRefusal($status, $body)
            ?? (trim((string) ($body['error'] ?? '')) ?: 'O Chat IA está indisponível (o MadBuilder recusou: HTTP ' . $status . ').');
    }

    /** 'd/m/Y H:i' no fuso do app; '' quando não dá para ler. */
    private static function localDateTime(mixed $iso): string
    {
        if (! is_string($iso) || $iso === '') {
            return '';
        }
        try {
            return \Illuminate\Support\Carbon::parse($iso)
                ->setTimezone((string) config('app.timezone', 'UTC'))
                ->format('d/m/Y H:i');
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Transporte padrão: POST no stream do builder (Node do embed) com os bytes
     * do SSE entregues a $feed conforme chegam.
     *
     * @param \Closure(string): bool $feed
     * @return array{0: bool, 1: int, 2: string} [ok, status HTTP, erro do cURL]
     */
    private static function curlStream(string $endpoint, string $token, string $body, \Closure $feed): array
    {
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: text/event-stream',
                'Authorization: Bearer ' . $token,
            ],
            CURLOPT_TIMEOUT        => 300,
            CURLOPT_CONNECTTIMEOUT => 15,
            // Watchdog de stream PARADO (não só de duração): <1 byte/s por
            // 90s = upstream travou — aborta com erro limpo em vez de
            // segurar o turno os 300s inteiros ("ficou preso").
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME  => 90,
            CURLOPT_WRITEFUNCTION  => fn ($ch, string $chunk): int => $feed($chunk) ? strlen($chunk) : 0, // 0 = aborta o curl
        ]);
        $ok     = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err    = curl_error($ch);
        curl_close($ch);

        return [$ok !== false, $status, $err];
    }

    /**
     * Troca o MAD_PROJECT_TOKEN por um embed JWT curto no builder (cache por
     * worker até 60s antes do exp). Endpoint do stream: o que a nuvem devolver,
     * senão config mad.ai.embed_stream_url.
     *
     * Sem sessão, `$refusal` diz ao usuário POR QUÊ — o chat desligado no
     * projeto, a franquia que acabou, o app sem vínculo — em vez da falha
     * genérica (null = sem motivo conhecido: MINT_UNAVAILABLE). `$refusalBody`
     * = corpo da recusa, para o `code`/`reset_at` seguirem até o iframe.
     *
     * @param array<string, mixed> $refusalBody
     * @return array{token: string, endpoint: string, exp: int}|null
     */
    private static function mintSession(?string &$refusal = null, array &$refusalBody = []): ?array
    {
        if (self::$session !== null && self::$session['exp'] - time() > 60) {
            return self::$session;
        }

        $builderUrl   = rtrim((string) config('mad.builder.url'), '/');
        $projectToken = (string) config('mad.builder.token');
        if ($builderUrl === '' || $projectToken === '') {
            $refusal = self::NOT_LINKED;

            return null;
        }

        try {
            $resp = Http::withToken($projectToken)
                ->timeout(15)
                ->post($builderUrl . '/api/embed-llm/session', [
                    'end_user_id' => (string) (session('userid') ?: ''),
                ]);
        } catch (\Throwable $e) {
            \error_log('[coding-plan] mint: ' . $e->getMessage());

            return null;
        }
        if (! $resp->successful()) {
            \error_log('[coding-plan] mint HTTP ' . $resp->status() . ': ' . mb_substr((string) $resp->body(), 0, 200));
            $refusalBody = (array) $resp->json();
            $refusal     = self::refusalMessage($resp->status(), $refusalBody);

            return null;
        }

        $data  = (array) $resp->json();
        $token = (string) ($data['token'] ?? '');
        if ($token === '') {
            return null;
        }
        $endpoint = (string) ($data['agent_endpoint'] ?? '');
        if ($endpoint === '') {
            $endpoint = (string) config('mad.ai.embed_stream_url', '');
        }
        if ($endpoint === '') {
            return null;
        }

        return self::$session = [
            'token'    => $token,
            'endpoint' => $endpoint,
            'exp'      => time() + (int) ($data['expires_in'] ?? 900),
        ];
    }

    /**
     * Sessão do modo proxy: o próprio MAD_PROJECT_TOKEN autentica cada rodada
     * no /api/app/ai/chat da plataforma (sem mint, sem expiração local).
     *
     * @return array{token: string, endpoint: string, exp: int}|null
     */
    private static function proxySession(?string &$refusal = null): ?array
    {
        $builderUrl   = rtrim((string) config('mad.builder.url'), '/');
        $projectToken = (string) config('mad.builder.token');
        if ($builderUrl === '' || $projectToken === '') {
            $refusal = self::NOT_LINKED;

            return null;
        }

        return ['token' => $projectToken, 'endpoint' => $builderUrl . '/api/app/ai/chat', 'exp' => PHP_INT_MAX];
    }
}
