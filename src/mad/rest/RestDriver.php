<?php

namespace Mad\Rest;

use Illuminate\Support\Facades\Route;
use Mad\Http\Middleware\RestDriverHmac;
use Mad\Support\MadEnv;

/**
 * Configuração/gate do Driver REST. Fail-closed: desabilitado por padrão. Lê
 * `config('mad.rest_driver.*')` com fallback p/ env (robusto em apps gerados
 * que ainda não publicaram o bloco no config/mad.php).
 */
class RestDriver
{
    /**
     * Registra as 4 rotas do driver (ping/introspect/run/plan) sob o path
     * configurado, atrás do HMAC + throttle. Chamado pelo MadServiceProvider
     * quando habilitado (e pelos testes). Idempotente o suficiente p/ uso único.
     */
    public static function registerRoutes(): void
    {
        Route::middleware([RestDriverHmac::class, 'throttle:mad-rest-driver'])
            ->prefix(self::path())
            ->name('mad.rest-driver.')
            ->group(function () {
                Route::post('ping', [RestDriverController::class, 'ping'])->name('ping');
                Route::post('introspect', [RestDriverController::class, 'introspect'])->name('introspect');
                Route::post('run', [RestDriverController::class, 'run'])->name('run');
                Route::post('update', [RestDriverController::class, 'update'])->name('update');
                Route::post('plan', [RestDriverController::class, 'plan'])->name('plan');
            });
    }

    /**
     * Ligado se o config OU a variável `MAD_REST_DRIVER_ENABLED` disser que
     * sim. A variável é lida por MadEnv (`$_ENV`/`$_SERVER`/`getenv`): o
     * `config/mad.php` dos apps até a 5.376.4 a lia com `getenv()`, cego para
     * o `.env` quando o servidor desliga `putenv` (aaPanel) — o config saía
     * `false` e, como só `null` caía no ambiente, o driver ficava desligado
     * com a variável `true` no `.env` (fórum #459). Sem nenhum dos dois,
     * desligado (fail-closed).
     */
    public static function enabled(): bool
    {
        return filter_var(config('mad.rest_driver.enabled'), FILTER_VALIDATE_BOOLEAN)
            || filter_var(MadEnv::get('MAD_REST_DRIVER_ENABLED'), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Path relativo do endpoint (sem barras nas pontas). Default `_mad/rest-driver`.
     * A variável vem antes: o config antigo, sem `putenv`, já chega com o
     * padrão preenchido e esconderia o path pedido no `.env`.
     */
    public static function path(): string
    {
        $p = MadEnv::get('MAD_REST_DRIVER_PATH') ?? (config('mad.rest_driver.path') ?: '_mad/rest-driver');
        return trim((string) $p, '/');
    }

    /** Projeto da nuvem pareado com este app (canal de presença do Database Manager); 0 = nenhum. */
    public static function cloudProjectId(): int
    {
        return (int) (config('mad.rest_driver.cloud_project_id') ?: (MadEnv::get('MAD_REST_DRIVER_CLOUD_PROJECT_ID') ?? 0));
    }

    /** Janela de validade do timestamp (anti-replay), em segundos. */
    public static function windowSeconds(): int
    {
        return (int) (config('mad.rest_driver.window_seconds') ?: 300);
    }

    /** Limite de requisições por minuto, por chave. */
    public static function rateLimit(): int
    {
        return (int) (config('mad.rest_driver.rate_limit') ?: 120);
    }

    /** Conexão padrão quando a chave não fixa uma. */
    public static function defaultConnection(): string
    {
        return (string) (config('mad.rest_driver.connection') ?: (MadEnv::get('MAD_REST_DRIVER_CONNECTION') ?? config('database.default')));
    }
}
