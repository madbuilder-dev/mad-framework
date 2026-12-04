<?php

namespace Mad\Support;

/**
 * Variável de ambiente lida onde o `.env` realmente chega.
 *
 * O Laravel carrega o `.env` em `$_ENV` e `$_SERVER` sempre; em `getenv()`
 * só quando `putenv()` está liberado. Hospedagem que põe `putenv` em
 * `disable_functions` (padrão do aaPanel, comum em painéis compartilhados)
 * deixa o `getenv()` cego para tudo o que está no `.env`: um
 * `MAD_REST_DRIVER_ENABLED=true` ali não ligava o Driver REST (fórum #459).
 *
 * Ordem: `$_ENV`, `$_SERVER`, `getenv()` — a mesma fonte do `env()` do
 * Laravel, mas sem depender do repositório dele (vale fora do container e
 * com o config em cache, quando o `.env` não é carregado e só sobra o
 * ambiente real do processo).
 *
 * Com o config em cache (`config:cache`) o Laravel não carrega o `.env`, e no
 * servidor web sobra só o ambiente do processo, quase sempre vazio. Para as
 * variáveis que o framework lê fora de `config/`, {@see CACHED} diz quais são
 * e o `config/mad-defaults.php` do pacote guarda o valor delas em
 * `config('mad.env')`, que vai junto para o cache. É a última fonte.
 *
 * Vazio conta como ausente: quem decide o padrão é quem chama (fail-closed).
 */
final class MadEnv
{
    /**
     * Variáveis lidas fora de `config/` pelo framework. Leitura nova com
     * {@see get()} numa variável que não tem chave própria em `config/` entra
     * aqui; sem isso ela volta vazia com o config em cache
     * (tests/Feature/ConfigCacheParityTest cobra).
     *
     * @var list<string>
     */
    public const CACHED = [
        'ANTHROPIC_API_KEY', 'ANTHROPIC_URL',
        'OPENROUTER_API_KEY', 'OPENROUTER_URL',
        'GEMINI_API_KEY', 'GEMINI_URL',
        'OPENAI_API_KEY', 'OPENAI_URL',
        'XAI_API_KEY', 'XAI_URL',
        'APP_TIMEZONE',
        'DB_CONNECTION_NAMES',
        'DB_MAD_SSL_CA', 'DB_MAD_SSL_CERT', 'DB_MAD_SSL_KEY', 'DB_MAD_SSL_VERIFY', 'MYSQL_ATTR_SSL_CA',
        'INSTALL_TOKEN',
        'MAD_FRAMEABLE',
        'MAD_AGENT_BRIDGE', 'MAD_AGENT_BRIDGE_ORIGINS', 'MAD_PREVIEW_LOGIN_SECRET', 'MAD_SOURCE_MARKERS',
        'MAD_REST_DRIVER_ENABLED', 'MAD_REST_DRIVER_PATH', 'MAD_REST_DRIVER_CONNECTION',
        'MAD_REST_DRIVER_CLOUD_PROJECT_ID', 'MAD_REST_DRIVER_READONLY',
        'MAD_REST_DRIVER_KEY_ID', 'MAD_REST_DRIVER_SECRET',
        'MAD_SEARCH_PROVIDERS',
        'TRUSTED_PROXIES',
    ];

    /** Valor cru (texto) da variável, ou `null` se ausente/vazia. */
    public static function get(string $key): ?string
    {
        return self::process($key) ?? self::fromConfig($key);
    }

    /**
     * Só o ambiente do processo, sem o que o cache da configuração guardou: para
     * quem precisa saber como o app sobe SEM esse cache.
     */
    public static function process(string $key): ?string
    {
        foreach ([$_ENV[$key] ?? null, $_SERVER[$key] ?? null] as $v) {
            if (is_scalar($v) && trim((string) $v) !== '') {
                return trim((string) $v);
            }
        }
        $v = getenv($key);

        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }

    /** A variável está ligada? Mesma leitura do `(bool) env(...)` do Laravel. */
    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key);

        return $v === null
            ? $default
            : ! in_array(strtolower($v), ['0', 'false', '(false)', 'null', '(null)', 'empty', '(empty)'], true);
    }

    /**
     * O que vai para `config('mad.env')`: só o que tem valor agora.
     *
     * @return array<string, string>
     */
    public static function snapshot(): array
    {
        $out = [];
        foreach (self::CACHED as $key) {
            if (($v = self::get($key)) !== null) {
                $out[$key] = $v;
            }
        }

        return $out;
    }

    private static function fromConfig(string $key): ?string
    {
        // Só com o config em cache: fora disso o ambiente já respondeu, e uma
        // variável retirada do processo não pode voltar pelo config da subida.
        try {
            if (! function_exists('app') || ! app()->bound('config')
                || ! method_exists(app(), 'configurationIsCached') || ! app()->configurationIsCached()) {
                return null;
            }
            $v = config('mad.env.' . $key);
        } catch (\Throwable) {
            return null;
        }

        return is_string($v) && $v !== '' ? $v : null;
    }
}
