<?php

/**
 * Defaults do pacote mesclados em config('mad') via mergeConfigFrom — rede para
 * apps que atualizam SÓ o vendor (Central de Comando → card Mad Framework) e
 * ainda não têm as chaves novas no config/mad.php próprio.
 *
 * mergeConfigFrom mescla APENAS o nível raiz: um app cujo config/mad.php já
 * declara a chave ('cep') vence por inteiro. Caveat Laravel: o merge é PULADO
 * quando a config está cacheada (config:cache) — nesses apps a chave nova só
 * existe depois de recachear.
 *
 * Mantenha este arquivo MÍNIMO: só chaves que o runtime lê com fallback seguro
 * (a ausência delas não pode quebrar nada).
 */
return [
    // Variáveis que o framework lê fora de config/, guardadas aqui para
    // continuarem valendo com o config em cache. Ver Mad\Support\MadEnv.
    'env' => \Mad\Support\MadEnv::snapshot(),
    // Chave geral do login pela API para o config/mad.php anterior a
    // `api.auth.enabled`. Fora do `env` de propósito: em branco desliga.
    'api_auth_enabled' => env('MAD_API_AUTH_ENABLED', true),
    // Ver a doc completa no config/mad.php do template (seção 'shared_connections').
    'shared_connections' => (bool) env('MAD_DB_SHARED_CONNECTIONS', false),
    // Ver a doc completa no config/mad.php do template (seção 'cep').
    'cep' => [
        'auto_create' => filter_var(env('MAD_CEP_AUTO_CREATE', false), FILTER_VALIDATE_BOOL),
    ],
    // Ver a doc completa no config/mad.php do template (seção 'sql_log').
    'sql_log' => [
        'enabled' => filter_var(env('MAD_SQL_LOG', false), FILTER_VALIDATE_BOOL),
    ],
    // Ver a doc completa no config/mad.php do template (seção 'toast_user_name').
    'toast_user_name' => [
        'enabled' => filter_var(env('MAD_TOAST_USER_NAME', false), FILTER_VALIDATE_BOOL),
    ],
    // Ver a doc completa no config/mad.php do template (seção 'autocomplete_off').
    'autocomplete_off' => [
        'enabled' => filter_var(env('MAD_AUTOCOMPLETE_OFF', false), FILTER_VALIDATE_BOOL),
    ],
    // Ver a doc completa no config/mad.php do template (seção 'toast_position').
    'toast_position' => env('MAD_TOAST_POSITION', ''),
    // Faixa do ambiente no topo e na entrada (fórum #637, Mad\Support\EnvironmentBar).
    // Vazio = sem faixa. `staging` vem do MadCloud e `test_online` da plataforma.
    'environment' => [
        'name' => env('MAD_ENVIRONMENT_NAME', ''),
        'color' => env('MAD_ENVIRONMENT_COLOR', ''),
        'staging' => env('MAD_STAGING', false),
        'test_online' => env('MAD_TEST_ONLINE', false),
    ],
    // Ver a doc completa no config/mad.php do template (seção 'migrations').
    'migrations' => [
        'skip_superseded_revisions' => filter_var(env('MAD_MIGRATIONS_SKIP_SUPERSEDED', true), FILTER_VALIDATE_BOOL),
        'superseded_archive' => env('MAD_MIGRATIONS_SUPERSEDED_ARCHIVE'),
    ],
    // Ver a doc completa no config/mad.php do template (seção 'export').
    'export' => [
        'meta' => [
            'xlsx' => filter_var(env('MAD_EXPORT_META_XLSX', false), FILTER_VALIDATE_BOOL),
            'csv'  => filter_var(env('MAD_EXPORT_META_CSV', false), FILTER_VALIDATE_BOOL),
            'pdf'  => filter_var(env('MAD_EXPORT_META_PDF', false), FILTER_VALIDATE_BOOL),
        ],
    ],
    // Ver a doc completa no config/mad.php do template (seção 'shell').
    'shell' => [
        'embed_content' => filter_var(env('MAD_SHELL_EMBED_CONTENT', true), FILTER_VALIDATE_BOOL),
        'embed_except' => env('MAD_SHELL_EMBED_EXCEPT', ''),
    ],
];
