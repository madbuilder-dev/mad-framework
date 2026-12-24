<?php

namespace Mad\Database;

/**
 * DataScope — "de quem são estes dados" no request corrente, para o que fica
 * FORA da query Eloquent: chaves de cache/memo e os caminhos crus (MCP, SQL de
 * widget, log de alterações, conciliação).
 *
 * Por que existe: o escopo de unidade/tenant (BelongsToUnit / BelongsToTenant)
 * só vale DENTRO da query. Um memo em `static` sobrevive ao request num worker
 * persistente (Octane) e devolvia à unidade B as opções de filtro, os rótulos
 * de FK e o painel cacheado que a query escopada tinha carregado para a
 * unidade A — a query nem chegava a rodar. Ver docs/multi-tenancy.md.
 *
 *  - {@see active()}  : Multi-unidade (mad.general.multiunit) ou tenant em pool
 *                       (mad.tenant.row_scope_enabled) ligados.
 *  - {@see cacheKey()}: segmento de chave para cache PERSISTENTE (facade Cache).
 *                       Vazio com a tenancy desligada — a chave de um app de
 *                       unidade única não muda.
 *  - {@see databaseKey()}: segmento de chave do BANCO FÍSICO, para cache
 *                       persistente no modo Dedicado (um banco por empresa): a
 *                       conexão mantém o nome e troca de banco a cada request.
 *                       Vazio em app sem banco por empresa.
 *  - {@see memo()}    : memo POR REQUEST (binding `scoped` do container: o
 *                       Octane e o queue worker descartam a cada request/job),
 *                       com a chave já prefixada pelo escopo — trocar de
 *                       unidade no meio do processo (job, teste) não reaproveita.
 */
final class DataScope
{
    private const MEMO_BINDING = 'mad.data_scope.memo';

    /** Row-scope por unidade ligado no app (flag global do BelongsToUnit). */
    public static function unitScopeActive(): bool
    {
        return (string) self::config('mad.general.multiunit', '0') === '1';
    }

    /** Row-scope por tenant (modo pool) ligado no app. */
    public static function tenantScopeActive(): bool
    {
        return (bool) self::config('mad.tenant.row_scope_enabled', false);
    }

    public static function active(): bool
    {
        return self::unitScopeActive() || self::tenantScopeActive();
    }

    /**
     * Segmento de chave do escopo corrente: `t{tenant}.u{unidade}` (+ `.adm` na
     * visão de todas as empresas do administrador do dono, + `.us{usuário}` com
     * $withUser). String vazia quando a tenancy está desligada e $force é
     * false — assim nenhuma chave de app de unidade única muda.
     */
    public static function cacheKey(bool $withUser = false, bool $force = false): string
    {
        // Visão do administrador (AdminScope): a leitura não filtra empresa nem
        // unidade — nem o filtro por unidade gerado no model, que existe sem a
        // tenancy ligada. A chave tem que ser SEMPRE própria: sem `.adm` um
        // usuário comum receberia o painel/memo do administrador (ou o inverso).
        // Opção desligada: readsAll() é false e a chave é a de sempre.
        $adminAll = AdminScope::readsAll();
        if (! $force && ! $adminAll && ! self::active()) {
            return '';
        }

        // `.u` = unidades que a leitura enxerga: o id da ativa (a chave de
        // sempre) ou, no modo "todas as unidades", o hash da lista do usuário.
        $key = 't' . (TenantContext::id() ?? '-') . '.u' . UnitContext::scopeKey();
        if ($adminAll) {
            $key .= '.adm';
        }
        if ($withUser) {
            $key .= '.us' . (self::userId() ?? '-');
        }

        return $key;
    }

    /**
     * Segmento de chave do banco físico por trás da conexão (sem argumento: de
     * todas as conexões que mudam por empresa), para o que fica guardado ALÉM
     * do request. No modo Dedicado o nome da conexão é o mesmo em todas as
     * empresas, então nome + SQL + bindings não dizem de quem é o dado.
     *
     * Sem banco por empresa devolve '' e nenhuma chave muda. Com ele, o banco
     * principal também ganha segmento: é mais um banco entre os das empresas.
     *
     * É um HMAC com a chave do app: nem host, nem usuário, nem nome do banco
     * aparecem na chave, e a senha não entra na conta. O usuário entra porque em
     * alguns bancos ele define o schema (Oracle; `"$user"` no PostgreSQL).
     */
    public static function databaseKey(?string $connection = null): string
    {
        if (! self::databasePerTenant()) {
            return '';
        }

        $names = $connection !== null
            ? [$connection]
            : (array) self::config('mad.tenant.data_connections', ['business', 'comm', 'ged', 'ai']);

        $parts = [];
        foreach ($names as $name) {
            // A config DECLARADA agora, não a do objeto Connection: um builder
            // criado antes da troca reconecta pelo nome, no banco atual.
            $config = self::config('database.connections.' . $name, null);
            if (is_array($config)) {
                $parts[(string) $name] = self::databaseIdentity($config);
            }
        }
        if ($parts === []) {
            return '';
        }
        ksort($parts);

        return 'db' . substr(hash_hmac(
            'sha256',
            (string) json_encode($parts, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            (string) self::config('app.key', ''),
        ), 0, 24);
    }

    /** Cada empresa pode ter o próprio banco (modo Dedicado), ou uma já está aplicada agora. */
    private static function databasePerTenant(): bool
    {
        if ((string) self::config('mad.general.multi_database', '0') === '1') {
            return true;
        }

        return self::tenantConnection() !== '';
    }

    /**
     * O que diz QUAL banco é. Sai a senha (inclusive a da `url` e a dos hosts de
     * leitura/escrita) e o que não muda o banco; chave desconhecida fica — na
     * dúvida são bancos diferentes.
     *
     * @internal também de {@see MadRecordFiles::databaseId()}
     */
    public static function databaseIdentity(array $config): array
    {
        if (is_string($config['url'] ?? null) && $config['url'] !== '') {
            try {
                $config = (new \Illuminate\Support\ConfigurationUrlParser())->parseConfiguration($config);
            } catch (\Throwable) {
                // url inválida: fica de fora do cálculo como a senha.
            }
        }
        unset($config['url'], $config['password'], $config['options'], $config['name']);

        foreach ($config as $key => $value) {
            if (is_array($value)) {
                $config[$key] = self::databaseIdentity($value);
            }
        }
        ksort($config);

        return $config;
    }

    /**
     * Escopo corrente + o banco da empresa aplicada (modo Dedicado: a conexão
     * mantém o nome e troca de banco). Para o memo em `static` que precisa
     * durar mais que o request: sem isto, num processo que atende vários
     * requests, o dado de uma empresa ou unidade responde pela seguinte.
     */
    public static function processKey(): string
    {
        return self::cacheKey(false, true) . '@' . self::tenantConnection();
    }

    /** Conexão da empresa aplicada agora ('' = banco principal, ou app sem banco por empresa). */
    public static function tenantConnection(): string
    {
        try {
            return class_exists('\\TenantConnectionResolver') ? (string) \TenantConnectionResolver::current() : '';
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Memo por request, isolado por escopo (tenant/unidade/usuário). Fora de um
     * app Laravel (sem container) só computa.
     *
     * A chave não traz o banco físico: um comando ou job que aplica uma empresa
     * depois da outra, sem descartar o container, põe {@see tenantConnection()}
     * na própria chave.
     *
     * @template T
     * @param callable(): T $compute
     * @return T
     */
    public static function memo(string $bucket, string $key, callable $compute): mixed
    {
        $store = self::store();
        if ($store === null) {
            return $compute();
        }

        $k = $bucket . '|' . self::cacheKey(true, true) . '|' . $key;
        if (! array_key_exists($k, $store->items)) {
            $store->items[$k] = $compute();
        }

        return $store->items[$k];
    }

    /** Esvazia um bucket do memo (ou todos) — testes e quem invalida na mão. */
    public static function flushMemo(?string $bucket = null): void
    {
        $store = self::store();
        if ($store === null) {
            return;
        }
        if ($bucket === null) {
            $store->items = [];

            return;
        }
        foreach (array_keys($store->items) as $k) {
            if (str_starts_with((string) $k, $bucket . '|')) {
                unset($store->items[$k]);
            }
        }
    }

    /** Usuário do request (o app gerado identifica por session('userid'), não pelo guard). */
    public static function userId(): ?int
    {
        try {
            $v = (function_exists('session') && app()->bound('session')) ? session('userid') : null;
        } catch (\Throwable) {
            $v = null;
        }

        return ($v === null || $v === '') ? null : (int) $v;
    }

    private static function store(): ?object
    {
        try {
            if (! function_exists('app')) {
                return null;
            }
            $app = app();
            if (! $app->bound(self::MEMO_BINDING)) {
                $app->scoped(self::MEMO_BINDING, static fn () => new class {
                    /** @var array<string, mixed> */
                    public array $items = [];
                });
            }

            return $app->make(self::MEMO_BINDING);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function config(string $key, mixed $default): mixed
    {
        try {
            return function_exists('config') ? config($key, $default) : $default;
        } catch (\Throwable) {
            return $default;
        }
    }
}
