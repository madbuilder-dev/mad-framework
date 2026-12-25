<?php

namespace Mad\Ai;

use Laravel\Mcp\Request as McpRequest;
use Laravel\Mcp\Response as McpResponse;
use Mad\Database\OpenTransactions;
use Mad\Database\UnclosedTransactionException;
use Mad\Mcp\McpCustomTool;
use Mad\Mcp\McpManifest;
use Mad\Mcp\McpManifestLoader;
use Mad\Mcp\McpManifestTool;
use Mad\Mcp\McpToolFactory;
use Mad\Mcp\McpToolFailure;

/**
 * McpToolCaller — executa as tools do MCP IN-PROCESS (sem loopback HTTP).
 *
 * Reusa o motor por manifest: McpToolFactory::build() gera as instancias (ja
 * filtradas por permissao via shouldRegister sob o McpCurrentUser corrente) e
 * cada tool e chamada via $tool->handle(new Laravel\Mcp\Request($args)). O
 * resultado e extraido do Laravel\Mcp\Response (Response::json/error) e emitido
 * como evento SSE tool_use_end.
 *
 * Permissoes, mascaramento de PII e auditoria continuam acontecendo DENTRO das
 * tools do manifest — aqui so orquestramos e cronometramos.
 */
final class McpToolCaller
{
    private McpManifest $manifest;

    /** @var array<string, McpManifestTool> tools permitidas, por nome PUBLICO */
    private array $tools = [];

    /** @var array<string, array<string, mixed>> spec do manifest, por nome PUBLICO */
    private array $specs = [];

    public function __construct(?McpManifest $manifest = null)
    {
        $this->manifest = $manifest ?? McpManifestLoader::load();

        foreach (McpToolFactory::build($this->manifest) as $tool) {
            if ($tool instanceof McpManifestTool && $tool->shouldRegister()) {
                $this->tools[self::publicName($tool->name())] = $tool;
            }
        }

        foreach ($this->manifest->tools() as $spec) {
            $id = (string) ($spec['id'] ?? '');
            if ($id !== '') {
                $this->specs[self::publicName($id)] = $spec;
            }
        }
    }

    /**
     * Nome PUBLICO da tool p/ o loop do agente: `ns.slug` -> `ns__slug`.
     * A Anthropic (direta ou via OpenRouter/Bedrock/Vertex) exige tool name
     * `^[a-zA-Z0-9_-]{1,128}$` — ponto e rejeitado com 400. O MCP server
     * externo (JSON-RPC) continua com os nomes canonicos do manifest.
     */
    public static function publicName(string $name): string
    {
        return str_replace('.', '__', $name);
    }

    /** Resolve nome publico OU canonico (alias p/ favoritos/pendencias legados). */
    private function key(string $name): string
    {
        return isset($this->tools[$name]) || isset($this->specs[$name])
            ? $name
            : self::publicName($name);
    }

    public function manifest(): McpManifest
    {
        return $this->manifest;
    }

    /** @return array<string, McpManifestTool> */
    public function allowedTools(): array
    {
        return $this->tools;
    }

    /**
     * Tools que vão ao MODELO no Chat IA (fw#656). Com o SQL livre no chat
     * ($sql = query_db e widgets ligados), as list_/read_ das tabelas em
     * `mad.ai.hide_read_tools` ('*' = todas) ficam de fora: a concessão delas
     * continua abrindo a tabela no SQL ({@see McpAccess}) e o esquema de cada
     * uma deixa de ir em toda rodada. Tabela que o SQL não lê (protegida, fora
     * do manifest, `mad.ai.sql_excluded_tables`) mantém a tool. Por nome a
     * tool segue executável (has/invoke: favoritos, widget com fonte de tool).
     * Sem a chave: o mesmo que allowedTools().
     *
     * @return array<string, McpManifestTool>
     */
    public function modelTools(bool $sql): array
    {
        $hide = config('mad.ai.hide_read_tools', []);
        if (! $sql || $hide === [] || $hide === '' || $hide === null) {
            return $this->tools;
        }

        $access = \Mad\Mcp\McpAccess::for($this->manifest);
        $out    = [];
        foreach ($this->tools as $name => $tool) {
            $spec   = $this->specs[$name] ?? [];
            $entity = trim((string) ($spec['entity'] ?? ''));
            if ($entity !== ''
                && strtolower((string) ($spec['kind'] ?? 'crud')) === 'crud'
                && in_array(strtolower((string) ($spec['verb'] ?? '')), ['list', 'read'], true)
                && \Mad\Mcp\McpAccess::listed('mad.ai.hide_read_tools', $entity)
                && $access->canRead($entity)) {
                continue;
            }
            $out[$name] = $tool;
        }

        return $out;
    }

    public function has(string $name): bool
    {
        return isset($this->tools[$this->key($name)]);
    }

    /** @return array<string, mixed>|null */
    public function spec(string $name): ?array
    {
        return $this->specs[$this->key($name)] ?? null;
    }

    /** Tool de escrita? (create/update/del, acao custom que nao so le, ou confirm). */
    public function isWrite(string $name): bool
    {
        $spec = $this->spec($name);

        return $spec !== null && self::specIsWrite($spec);
    }

    /**
     * Criterio unico de escrita sobre o spec do manifest: CRUD create/update/del;
     * acao `custom` sem `read_only` (mesmo sem `confirm` — a acao roda codigo do
     * app, que pode gravar); qualquer tool marcada `confirm`.
     *
     * @param array<string, mixed> $spec
     */
    public static function specIsWrite(array $spec): bool
    {
        $verb = (string) ($spec['verb'] ?? '');
        if (in_array($verb, ['create', 'update', 'del'], true)) {
            return true;
        }
        if (strtolower((string) ($spec['kind'] ?? '')) === 'custom' && ! McpCustomTool::specReadOnly($spec)) {
            return true;
        }

        return ! empty($spec['confirm']);
    }

    public function isDestructive(string $name): bool
    {
        $spec = $this->spec($name);

        return $spec !== null && (string) ($spec['verb'] ?? '') === 'del';
    }

    /**
     * Executa a tool in-process e emite tool_use_end (sink null = execucao
     * silenciosa, fora de stream — ex.: compile/replay de favorito).
     *
     * `confirm` NUNCA vem de quem chama: o argumento e descartado sempre (o
     * modelo podia mandar confirm=true e gravar sem cartao). Escrita so roda com
     * $confirmed=true — a execucao do turno de aprovacao (resolveConfirm), que
     * entao injeta confirm=true (McpCrudTool/McpCustomTool reexigem no request).
     * Escrita sem $confirmed = erro, banco intacto (fail-closed).
     *
     * @param array<string, mixed> $args
     * @return array{result: mixed, ok: bool, ms: int}
     */
    public function invoke(string $name, array $args, ?SseSink $sink = null, bool $confirmed = false): array
    {
        $t0 = microtime(true);

        $name = $this->key($name);
        $tool = $this->tools[$name] ?? null;
        if ($tool === null) {
            $ms  = (int) round((microtime(true) - $t0) * 1000);
            $res = ['error' => "Ação '{$name}' indisponível ou sem permissão para este perfil."];
            $sink?->toolUseEnd($name, $args, $ms, $res, false);

            return ['result' => $res, 'ok' => false, 'ms' => $ms];
        }

        unset($args['confirm']);
        if ($this->isWrite($name)) {
            if (! $confirmed) {
                $ms  = (int) round((microtime(true) - $t0) * 1000);
                $res = ['error' => 'Esta ação grava dados e só roda depois que o usuário confirmar no cartão.'];
                $sink?->toolUseEnd($name, $args, $ms, $res, false);

                return ['result' => $res, 'ok' => false, 'ms' => $ms];
            }
            $args['confirm'] = true;
        }

        // Feedback imediato: o card da tool aparece "executando…" no instante
        // em que a consulta comeca (o end substitui com resultado/latencia).
        $label = $tool->label();
        $sink?->toolUseStart($name, $args, $label);

        try {
            $resp = OpenTransactions::guard(
                fn (): McpResponse => $tool->handle(new McpRequest($args)),
                fn (McpResponse $r): bool => $r->isError(),
            );
            [$result, $ok] = self::extract($resp);
        } catch (UnclosedTransactionException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $result = ['error' => McpToolFailure::text($e, $name)];
            $ok     = false;
        }

        $ms = (int) round((microtime(true) - $t0) * 1000);
        $sink?->toolUseEnd($name, $args, $ms, $result, $ok, $label);

        return ['result' => $result, 'ok' => $ok, 'ms' => $ms];
    }

    /**
     * Extrai o payload do Laravel\Mcp\Response. Response::json → JSON; Response::error
     * → texto puro (vira {message}).
     *
     * @return array{0: mixed, 1: bool}
     */
    private static function extract(McpResponse $resp): array
    {
        $ok   = ! $resp->isError();
        $text = (string) $resp->content();
        $decoded = json_decode($text, true);
        $result  = is_array($decoded) ? $decoded : ['message' => $text];

        return [$result, $ok];
    }
}
