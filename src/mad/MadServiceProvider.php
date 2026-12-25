<?php

namespace Mad;

use App\Http\Middleware\MadApiTenantMiddleware;
use App\Models\Log\Sql;
use HarryGulliford\Firebird\Connectors\FirebirdConnector;
use HarryGulliford\Firebird\FirebirdConnection;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Mad\Console\GridPurgeExportsCommand;
use Mad\Console\UploadsPruneEmptyCommand;
use Mad\Console\RestDriverInstallCommand;
use Mad\Console\TraceFlushCommand;
use Mad\Console\TraceInfraCommand;
use Mad\Console\WebhookCommand;
use Mad\Console\WebhookTickCommand;
use Mad\Core\AppConfig;
use Mad\Database\MadPostgresConnection;
use Mad\Http\Controllers\GridExportDownloadController;
use Mad\Http\Controllers\MadAppController;
use Mad\Http\Controllers\MadBlobDownloadController;
use Mad\Http\Controllers\MadDownloadController;
use Mad\Http\Middleware\MadAuthenticate;
use Mad\Http\Middleware\MadProgramPermission;
use Mad\Http\RequestId;
use Mad\Http\TransactionId;
use Mad\I18n\MadLang;
use Mad\Rest\RestDriver;
use Mad\Rest\RestDriverSigner;
use Mad\Util\MadSqlCollector;
use Mad\View\MadBlade;
use Mad\Web\BladeDirectives;
use Mad\Webhook\WebhookController;
use Mad\Webhook\WebhookDefinition;
use Mad\Webhook\WebhookProcessor;
use Mad\Webhook\WebhookRegistry;
use Yajra\Oci8\Connectors\OracleConnector;
use Yajra\Oci8\Oci8Connection;

/**
 * MadServiceProvider — boot completo da camada MAD num app Laravel.
 *
 * Registra: motor de views (MadBlade sobre illuminate/view), caminho dos
 * configs de banco legados (TConnection), tradutores, o endpoint reativo
 * do MadWire (POST /app/_mad-wire) e os assets publicáveis.
 *
 * O app consome via auto-discovery (extra.laravel.providers do composer.json
 * do package) — zero código MAD no AppServiceProvider.
 */
class MadServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Antes de qualquer coisa: um control endereçado com namespace errado
        // não pode matar a request (ver ControlNamespaceFallback). Só age depois
        // que o PSR-4 falhou, então não intercepta nada que já resolva.
        \Mad\Registry\ControlNamespaceFallback::register();

        // Defaults de config do pacote (chaves novas p/ apps que só atualizam o
        // vendor). Nível raiz apenas; skip quando config:cache — ver o arquivo.
        $this->mergeConfigFrom(__DIR__ . '/../../config/mad-defaults.php', 'mad');

        // Endereço MCP: aceita pedido de qualquer origem, com o token obrigatório de
        // sempre. O `*` do laravel/mcp não basta: com ele, `null` e origem que não
        // é http(s), como `vscode-file://`, ainda são recusados. Se o app escreveu a
        // lista do pacote no `config/mcp.php`, mesmo vazia, vale a regra do pacote.
        $this->app->bind(\Laravel\Mcp\Server\Middleware\ValidateOrigin::class, static fn () => new class {
            public function handle(\Illuminate\Http\Request $request, \Closure $next): mixed
            {
                return config('mcp.allowed_origins') === null
                    ? $next($request)
                    : (new \Laravel\Mcp\Server\Middleware\ValidateOrigin())->handle($request, $next);
            }
        });

        // Discos do app: o arquivo gravado com nome fora de UTF-8 continua abrindo,
        // aparecendo na lista e podendo ser excluído. Gerente do próprio app fica.
        $this->app->extend('filesystem', static fn ($manager, $app) => $manager::class === \Illuminate\Filesystem\FilesystemManager::class
            ? \Mad\Support\MadFilesystemManager::from($manager, $app)
            : $manager);

        // Cache de rotas mais velho que as rotas do app/framework: apaga antes de
        // o Laravel decidir entre carregar o cache ou as rotas (fórum #270).
        // Depois dos defaults acima: a configuração entra na conferência.
        \Mad\Support\MadRouteCacheGuard::forgetStale($this->app);
        if ($this->app->runningInConsole()) {
            \Mad\Support\MadRouteCacheGuard::fingerprint($this->app);
        }

        // Régua de consultas do pedido (cabeçalhos Server-Timing e X-Mad-Db).
        // No register: as consultas da subida dos providers também contam.
        if (config('app.debug') && ! $this->app->runningInConsole()) {
            \Mad\Support\QueryMeter::install($this->app);
        }
        // Memória do pedido e cache com carimbo: quem grava numa tabela vigiada
        // carimba sozinho.
        \Mad\Support\MadCache::listen($this->app['events']);
        // Valores em memória de cada trabalho da fila e de cada tarefa agendada.
        \Mad\Support\RunState::listen($this->app['events']);

        $this->registerTrace();
        $this->registerDatabaseDrivers();
        $this->registerSharedConnections();
        $this->registerMigrator();
        $this->registerDestructiveMigrate();

        if ($this->app->runningInConsole()) {
            $this->commands([
                TraceFlushCommand::class,
                TraceInfraCommand::class,
                GridPurgeExportsCommand::class,
                UploadsPruneEmptyCommand::class,
                RestDriverInstallCommand::class,
                \Mad\Console\RequestLogPurgeCommand::class,
                \Mad\Console\RouteCacheVerifiedCommand::class,
                \Mad\Console\MadLogCommand::class,
            ]);
        }

        // Fora do gate de console de propósito: a plataforma (e a Central de
        // Comando) chamam `Artisan::call('mad:webhook', …)` de dentro de uma
        // requisição web. `commands()` só registra um callback, não custa nada
        // a quem nunca sobe o Artisan.
        $this->commands([
            WebhookCommand::class,
            WebhookTickCommand::class,
            \Mad\Console\RoutineInstallCommand::class,
        ]);

        // Bibliotecas da plataforma com provider (app/config/platform-libs.json,
        // entregue pela concessão do projeto). Sem o arquivo, nada.
        \Mad\Extension\PlatformLibProviders::register($this->app);
    }

    /**
     * Envio acima do `post_max_size` do PHP: o Laravel recusa a requisição
     * (413, ValidatePostSize) antes de ela chegar à tela, com a página de erro
     * dele. Nas chamadas feitas pela tela a resposta passa a ser o aviso em
     * JSON — o tamanho enviado, o limite e "nada foi salvo" —, que o
     * mad-livewire.js mostra como aviso (MadComponentHandler::oversizedPostPayload).
     */
    private function bootOversizedPostNotice(): void
    {
        try {
            $handler = $this->app->make(\Illuminate\Contracts\Debug\ExceptionHandler::class);
        } catch (\Throwable) {
            return;
        }
        if (!method_exists($handler, 'renderable')) {
            return;
        }

        $handler->renderable(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, $request) {
            if (!$request->ajax() && !$request->expectsJson()) {
                return null;
            }
            $payload = \Mad\Component\MadComponentHandler::oversizedPostPayload();
            if ($payload === null) {
                return null;
            }
            $status = (int) $payload['status'];
            unset($payload['status']);

            return new \Illuminate\Http\JsonResponse(
                $payload,
                $status,
                ['Cache-Control' => 'no-store, private'],
                \Illuminate\Http\JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_UNESCAPED_UNICODE
            );
        });
    }

    /**
     * Estouro de memória deixa rastro (fw#438). O shutdown do Laravel libera só
     * 32 KB para reportar o fatal, e o caminho do relatório (contexto da
     * requisição, máscara de segredos, MadTrace) estourava de novo: nenhum log
     * saía, nem no stderr do container. Aqui:
     *   - a reserva sobe para 1 MB;
     *   - no relatório do fatal de memória, o limite sobe +64 MB e uma linha
     *     com a causa (mensagem, arquivo:linha, rota, pico) vai direto ao stderr;
     *   - a chamada da tela (JSON/MadWire) recebe uma mensagem legível no lugar
     *     do 500 genérico.
     */
    private function bootOutOfMemoryTrail(): void
    {
        if (class_exists(\Illuminate\Foundation\Bootstrap\HandleExceptions::class)
            && is_string(\Illuminate\Foundation\Bootstrap\HandleExceptions::$reservedMemory)
            && strlen(\Illuminate\Foundation\Bootstrap\HandleExceptions::$reservedMemory) < 1048576) {
            \Illuminate\Foundation\Bootstrap\HandleExceptions::$reservedMemory = str_repeat('x', 1048576);
        }
        try {
            $handler = $this->app->make(\Illuminate\Contracts\Debug\ExceptionHandler::class);
        } catch (\Throwable) {
            return;
        }
        if (method_exists($handler, 'reportable')) {
            $handler->reportable(function (\Symfony\Component\ErrorHandler\Error\FatalError $e) {
                if (\Mad\Support\MadOutOfMemory::is($e)) {
                    \Mad\Support\MadOutOfMemory::trail($e);
                }
            });
        }
        if (method_exists($handler, 'renderable')) {
            $handler->renderable(function (\Symfony\Component\ErrorHandler\Error\FatalError $e, $request) {
                // Fatal na tela que rodava dentro do casco: a página abre de novo
                // sem o conteúdo embutido e mostra o erro dentro do app.
                if (\Mad\Http\ShellContent::running()) {
                    return \Mad\Http\ShellContent::retryPlain();
                }
                if (!\Mad\Support\MadOutOfMemory::is($e) || (!$request->ajax() && !$request->expectsJson())) {
                    return null;
                }

                return new \Illuminate\Http\JsonResponse(
                    ['message' => \Mad\Support\MadOutOfMemory::userMessage()],
                    500,
                    ['Cache-Control' => 'no-store, private'],
                    \Illuminate\Http\JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_UNESCAPED_UNICODE
                );
            });
        }
    }

    public function boot(): void
    {
        $this->bootReceivedFiles();
        $this->bootOversizedPostNotice();
        $this->bootOutOfMemoryTrail();
        $this->bootPaths();
        $this->bootSubfolderUrls();
        $this->bootBlade();
        $this->bootDatabase();
        $this->bootTransactionCorrelation();
        $this->bootAiTurnUsage();
        $this->bootAiToolLoop();
        $this->bootTranslators();
        $this->bootRoutes();
        $this->bootSitePostLimiter();
        $this->bootRestDriver();
        $this->bootPublishing();
        $this->bootPublicAssets();
        // Fim de cada pedido e de cada comando (o agendador incluído).
        $this->app->terminating(static fn () => \Mad\Service\MadWorkFilesKeeper::run());
        $this->bootTrace();
        $this->bootSqlLog();
        $this->bootSchedulePause();
        $this->bootScheduleRunLog();
        $this->bootWebhooks();
        $this->bootRequestLogRetention();
        $this->bootGedTrashPurge();
        $this->bootWorkflowExternal();
        $this->bootApiAuth();
        $this->bootRoutines();
        // Arquivos das colunas `$madFiles` saem com o registro excluído de verdade (fórum #274).
        \Mad\Database\MadRecordFiles::listen($this->app['events']);
        $this->app->terminating(static fn () => \Mad\Database\MadRecordFiles::flush());
        // O arquivo de exemplo do modelo de importação sai com o modelo.
        \Mad\Rest\ImportTemplateRules::listen($this->app['events']);
        // Restaurar (SoftDeletes do Laravel) traz as filhas da mesma exclusão (fw#643).
        \Mad\Ui\MadRecordInUse::listen($this->app['events']);
        // Reação do chat: só texto curto, sem marcação.
        \Mad\Security\ChatReaction::listen($this->app['events']);
        // Cada login é de um cadastro só.
        \Mad\Security\UniqueLogin::listen($this->app['events']);
        $this->bootVibePreview();
        $this->bootApiRequestLog();
        $this->bootAppNotFound();
        $this->bootSocialAccountLink();
        self::applyTrustedProxies(config('mad.trusted_proxies', \Mad\Support\MadEnv::get('TRUSTED_PROXIES')));
        // Por último: o começo do pedido vem antes dos outros middlewares.
        \Mad\Support\RunState::serve($this->app);
    }

    /**
     * Formato dos arquivos do pedido, em todas as rotas. Registrado aqui para
     * valer também no app que só atualizou o framework.
     */
    private function bootReceivedFiles(): void
    {
        if (! $this->app->bound(\Illuminate\Contracts\Http\Kernel::class)) {
            return;
        }
        $kernel = $this->app->make(\Illuminate\Contracts\Http\Kernel::class);
        if (method_exists($kernel, 'prependMiddleware')) {
            $kernel->prependMiddleware(\Mad\Http\Middleware\KeepReceivedFiles::class);
        }
    }

    /**
     * Log de requisições da API REST (tipo `rest`, fórum #313): o grupo `api`
     * ganha o LogApiRequest. Aqui e não no `bootstrap/app.php`: vale para o
     * app que só atualizou o framework. O gate (MAD_REQUEST_LOG e o tipo) é
     * conferido a cada requisição, no terminate.
     */
    private function bootApiRequestLog(): void
    {
        $router = $this->app->make(\Illuminate\Routing\Router::class);
        if (! in_array(\Mad\Http\Middleware\LogApiRequest::class, $router->getMiddlewareGroups()['api'] ?? [], true)) {
            $router->pushMiddlewareToGroup('api', \Mad\Http\Middleware\LogApiRequest::class);
        }
    }

    /**
     * Primeira entrada com Google ou Microsoft numa conta que já tem senha. No
     * fim do grupo `web`, depois da sessão e do CSRF, e registrado aqui: vale
     * para o app que só atualizou o framework.
     */
    private function bootSocialAccountLink(): void
    {
        $router = $this->app->make(\Illuminate\Routing\Router::class);
        if (! in_array(\Mad\Http\Middleware\LinkSocialAccount::class, $router->getMiddlewareGroups()['web'] ?? [], true)) {
            $router->pushMiddlewareToGroup('web', \Mad\Http\Middleware\LinkSocialAccount::class);
        }
    }

    /**
     * Endereço do app que não existe, aberto por quem já entrou (fw#707): o 404
     * sai dentro da casca. O middleware é global porque o endereço sem rota não
     * passa pelo grupo `web`. O registro fica aqui, e não no AppServiceProvider
     * nem no `bootstrap/app.php`, que o "Atualizar código" da Central não leva:
     * a classe chega ao app pelo Código Fonte e o registro pelo Atualizar
     * framework. App sem a classe fica como antes.
     */
    private function bootAppNotFound(): void
    {
        $cls = 'App\\Http\\Middleware\\AppNotFoundInShell';
        if (! class_exists($cls) || ! $this->app->bound(\Illuminate\Contracts\Http\Kernel::class)) {
            return;
        }
        $kernel = $this->app->make(\Illuminate\Contracts\Http\Kernel::class);
        if (method_exists($kernel, 'pushMiddleware')) {
            $kernel->pushMiddleware($cls);
        }
    }

    /**
     * Modo Vibe (só no Teste Online — a plataforma escreve as chaves no `.env`
     * do container). Sem as chaves, nada é registrado: o app fica idêntico.
     */
    private function bootVibePreview(): void
    {
        if (\Mad\Support\VibePreview::agentBridge()) {
            // GLOBAL e na FRENTE de todos: vê a resposta que o handler de
            // exceção renderizou (404 sem rota, 419, 500) e a de manutenção.
            $this->app->make(\Illuminate\Contracts\Http\Kernel::class)
                ->prependMiddleware(\Mad\Http\Middleware\InjectAgentBridge::class);
        }

        if (\Mad\Support\VibePreview::previewLoginSecret() !== '') {
            // SSO do preview. GET (fora do CSRF) e FORA do log de requisições:
            // o token na query não pode ir parar no banco.
            Route::middleware(['web'])
                ->withoutMiddleware([\App\Http\Middleware\LogRequest::class])
                ->get('/__mad/preview-login', \Mad\Http\Controllers\PreviewLoginController::class)
                ->name('mad.preview-login');
        }
    }

    /**
     * Proxies confiáveis lidos DEPOIS do `.env`.
     *
     * O `bootstrap/app.php` lê `env('TRUSTED_PROXIES')` dentro do
     * `withMiddleware()`, que roda quando o kernel HTTP é montado — antes de o
     * `.env` ser carregado. Ali só vale variável do PROCESSO: no app publicado
     * por SSH, ZIP ou MadCloud a linha do `.env` era ignorada, e atrás de
     * nginx/Traefik todo visitante aparecia com o IP do proxy (o limite de
     * tentativas do login de um trancava o de todos). Aqui o `.env` já foi lido
     * (e `config:cache` também serve, pela chave `mad.trusted_proxies`).
     *
     * Num CONTAINER (Teste Online, MadCloud, hospedagem com Traefik) o proxy
     * conecta pela rede do Docker, não pelo loopback, e o app via o gateway
     * (172.18.0.1) como o endereço de todo mundo — inclusive na prova da
     * decisão do workflow, o IP que vai para o registro de aprovação (fw#470).
     * Lá, vazio, só loopback (`127.0.0.1,::1`, o padrão que o MadBuilder grava
     * no `.env` para o nginx do mesmo servidor) e `*` confiam nas sub-redes do
     * Docker ligadas ao container ({@see containerNetworks()}) mais o loopback.
     * O `*` do Laravel sozinho confia só no vizinho imediato: a cadeia chega
     * `<visitante>, 172.18.0.1` (o proxy do host entra pela ponte do Docker) e
     * o app parava no gateway (fw#470, reaberta).
     *
     * NÃO confia nas redes privadas inteiras nem em qualquer vizinho: quem
     * chega de IP privado (VPN, intranet, app hospedado na empresa) ou direto
     * de IP público não forja o X-Forwarded-For que vai para a prova da
     * decisão. Outro container na MESMA rede do Docker forja: no Teste Online a
     * rede dos apps é compartilhada (laboratório); em produção cada app tem a
     * própria. Sem a tabela de rotas, vazio/loopback caem nas redes privadas
     * ({@see CONTAINER_PROXIES}) e `*` fica como era.
     *
     * Lista com outro endereço é escolha de quem configurou e vale como está.
     * Fora de container, vazio = não mexe no que o `bootstrap/app.php` já
     * aplicou (não confia em ninguém). `none` = não confia em ninguém, nem no
     * container.
     *
     * @param  bool|null  $inContainer  null = detecta ({@see runningInContainer()})
     * @param  list<string>|null  $networks  null = lê ({@see containerNetworks()})
     */
    public static function applyTrustedProxies(mixed $raw, ?bool $inContainer = null, ?array $networks = null): void
    {
        $raw = trim((string) $raw);
        if (strtolower($raw) === 'none') {
            \Illuminate\Http\Middleware\TrustProxies::at(['none']);

            return;
        }
        $list = $raw === '' || $raw === '*' ? [] : array_values(array_filter(array_map('trim', explode(',', $raw))));
        $containerDefault = $raw === '*' || array_diff($list, ['127.0.0.1', '::1']) === [];
        if ($containerDefault && ($inContainer ?? self::runningInContainer())) {
            $networks ??= self::containerNetworks();
            if ($networks !== []) {
                \Illuminate\Http\Middleware\TrustProxies::at([...$networks, '127.0.0.1', '::1']);

                return;
            }
            if ($raw !== '*') {
                \Illuminate\Http\Middleware\TrustProxies::at(self::CONTAINER_PROXIES);

                return;
            }
        }
        if ($raw === '') {
            return;
        }
        \Illuminate\Http\Middleware\TrustProxies::at($raw === '*' ? '*' : $list);
    }

    /**
     * Sub-redes ligadas ao container, pela tabela de rotas (`/proc/net/route`),
     * em CIDR. Um container em duas redes (o app numa, o Traefik noutra) recebe
     * o proxy pela segunda, que não é a do gateway padrão: as duas entram. A
     * rota padrão (0.0.0.0/0) nunca. Vazio quando a tabela não é legível.
     *
     * @return list<string>
     */
    public static function containerNetworks(?string $routeTable = null): array
    {
        $routeTable ??= @is_readable('/proc/net/route') ? (string) @file_get_contents('/proc/net/route') : '';
        $out = [];
        foreach (array_slice(preg_split('/\R/', trim($routeTable)) ?: [], 1) as $line) {
            $c = preg_split('/\s+/', trim($line)) ?: [];
            if (count($c) < 8 || ! ctype_xdigit($c[1].$c[2].$c[7])) {
                continue;
            }
            [$dest, $gateway, $mask] = [self::routeIp($c[1]), self::routeIp($c[2]), self::routeIp($c[7])];
            $bits = substr_count(decbin((int) ip2long($mask)), '1');
            if ($gateway === '0.0.0.0' && $dest !== '0.0.0.0' && $bits > 0) {
                $out[] = $dest.'/'.$bits;
            }
        }

        return array_values(array_unique($out));
    }

    /** Endereço da tabela de rotas do kernel: hexadecimal, bytes em ordem inversa. */
    private static function routeIp(string $hex): string
    {
        return implode('.', array_reverse(array_map('hexdec', str_split(str_pad($hex, 8, '0', STR_PAD_LEFT), 2))));
    }

    /** Reserva do container sem tabela de rotas legível: redes privadas e loopback. */
    public const CONTAINER_PROXIES = [
        '127.0.0.1', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7',
    ];

    /**
     * O app roda dentro de um container (Docker ou Podman)? Com `open_basedir`
     * (Teste Online, hospedagem que tranca o PHP na pasta do app) o caminho fora
     * dela dá aviso, e no boot o Laravel faz do aviso uma exceção: o app não
     * subia. Fora do alcance = não é container, e `*` fica como era.
     */
    public static function runningInContainer(): bool
    {
        return @is_file('/.dockerenv') || @is_file('/run/.containerenv');
    }

    /**
     * Rotinas (`app/config/routines.json`, Mad\Routine): a exclusão do registro
     * de origem desfaz o que a rotina gerou (`on_delete`). O desfazer tem de
     * rodar ANTES do guard de integridade que o model gerado registra no
     * `booted()` (filho existe = recusa): listener ESPECÍFICO por origem, pelo
     * nome da classe (nada é carregado no boot), registrado agora e no
     * `eloquent.booting` de cada model; o curinga fica de reserva. Sem o
     * arquivo, nada é registrado nem consultado. O gatilho "ao salvar" mora no
     * `MadForm::save()`.
     */
    private function bootRoutines(): void
    {
        $events = $this->app['events'];
        \Mad\Routine\RoutineTriggers::listen($events);
        $events->listen('eloquent.booting: *', [\Mad\Routine\RoutineTriggers::class, 'booting']);
        $events->listen('eloquent.deleting: *', [\Mad\Routine\RoutineTriggers::class, 'deleting']);
    }

    /**
     * Webhooks recebidos — `POST /api/webhooks/{slug}` e
     * `POST /api/webhooks/{slug}/{key}` ({@see WebhookController}).
     *
     * Uma rota FIXA do framework atende todos os webhooks declarados em
     * `app/config/webhooks.json`: nenhuma rota é gerada por webhook, então o
     * `routes/api.php` do projeto não tem como derrubar o recurso.
     *
     * Tudo dentro do `booted`, que roda depois de TODOS os providers (os
     * arquivos de rota do app inclusive):
     *
     *  - a rota entra por último na coleção, e o Laravel casa a primeira que
     *    serve — uma rota do próprio projeto em `/api/webhooks/*` continua
     *    vencendo;
     *  - o limitador só é declarado se o app não declarou o seu
     *    (`RateLimiter::for('mad-webhook', …)` no app vence).
     *
     * Limitador NOMEADO, por slug + IP, com o limite da definição: o numérico
     * (`throttle:N,M`) contaria todos os webhooks no mesmo balde e não saberia
     * o limite de cada um. Slug desconhecido divide um balde só por IP, para
     * que sondar endereços não crie uma chave de cache por tentativa.
     *
     * Sem grupo `web`: sem sessão, sem cookie e sem CSRF. O `where()` nos dois
     * segmentos faz o que não tem forma de slug/chave nem chegar ao controller.
     */
    private function bootWebhooks(): void
    {
        $this->app->booted(static function (): void {
            if (RateLimiter::limiter('mad-webhook') === null) {
                RateLimiter::for('mad-webhook', static function (Request $request) {
                    $slug = (string) $request->route('slug');
                    $definition = WebhookRegistry::find($slug);

                    return Limit::perMinute($definition?->rateLimit ?? 60)
                        ->by('mad-webhook|' . ($definition !== null ? $slug : '?') . '|' . $request->ip());
                });
            }

            Route::post('/api/webhooks/{slug}/{key?}', WebhookController::class)
                ->where('slug', WebhookDefinition::SLUG_PATTERN)
                ->where('key', WebhookDefinition::KEY_PATTERN)
                ->middleware('throttle:mad-webhook')
                ->name('mad.webhook');
        });

        // Batimento do worker da fila: é por ele que o modo `auto` sabe se há
        // quem tire o job da fila. Dispara a cada volta do `queue:work`; a
        // gravação no cache é limitada a uma a cada 30 s.
        Event::listen(Looping::class, static fn () => WebhookProcessor::beat());

        // Manutenção a cada minuto (falhas com recuo, entregas paradas, limpeza).
        // Pulada enquanto o app não tem nenhum webhook definido.
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('mad:webhook:tick')
                ->everyMinute()
                ->withoutOverlapping(10)
                ->skip(static fn () => ! WebhookRegistry::hasDefinitions());
        });
    }

    /**
     * Prazo do log de requisições (fw#419): todo dia às 03:15 apaga o que
     * passou de `MAD_REQUEST_LOG_DAYS` (ou do prazo escolhido na tela Logs ›
     * Requisições). Aqui e não no `routes/console.php`: vale também para o app
     * que só atualizou o vendor. Pulado enquanto o app guarda tudo.
     */
    private function bootRequestLogRetention(): void
    {
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('mad:request-log:purge')
                ->dailyAt('03:15')
                ->withoutOverlapping(120)
                ->skip(static fn () => \Mad\Service\RequestLogRetention::days() <= 0);
        });
    }

    /**
     * Lixeira dos Documentos (GED, #689): todo dia às 03:30 exclui de vez, com o arquivo, o que está na lixeira há mais que o prazo
     * de Preferências › GED ("Dias de retenção na lixeira"; 30 sem preferência). A limpeza existia e nada a chamava: a lixeira nunca
     * esvaziava. Aqui e não no `routes/console.php`, como o prazo do log de requisições: vale também para o app que só atualizou o
     * vendor, e o "Aprovar" dos agendamentos (que regrava o console.php inteiro) não a apaga. Só no app que tem o GED; pulada sem as
     * tabelas e com prazo 0 ou inválido — o `purgeExpired` de antes do #689, que o app pode ainda ter, leria 0 como "apagar tudo".
     */
    private function bootGedTrashPurge(): void
    {
        if (! class_exists(\App\Service\Ged\GedTrashService::class)) {
            return;
        }
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->call(static fn () => \App\Service\Ged\GedTrashService::purgeExpired())
                ->name('ged:purge-trash')
                ->dailyAt('03:30')
                ->withoutOverlapping(120)
                ->skip(static fn () => ! self::gedTrashPurgeReady());
        });
    }

    /** O GED tem as tabelas e o prazo da lixeira é um número de dias acima de zero? */
    private static function gedTrashPurgeReady(): bool
    {
        try {
            $days = (int) \App\Service\Ged\GedSettingsService::get('trash_retention_days', '30');

            return $days > 0 && \Illuminate\Support\Facades\Schema::connection('ged')->hasTable('mad_ged_document');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Decisão da pessoa externa do workflow (fw#456): `GET|POST
     * /wf/decide/{token}`, fora do login, com limitador `mad-wf-decide` por
     * IP (30/min; o do app vence). No `booted`, como os webhooks: o
     * `routes/web.php` do projeto pode ser trocado inteiro. Só registra com o
     * controller do esqueleto; rota do projeto no mesmo endereço vence.
     */
    private function bootWorkflowExternal(): void
    {
        $this->app->booted(static function (): void {
            self::registerWorkflowExternalRoutes();
        });
    }

    public static function registerWorkflowExternalRoutes(
        string $controller = 'App\\Http\\Controllers\\Workflow\\WfExternalDecisionController',
    ): bool {
        if (! class_exists($controller)) {
            return false;
        }
        if (RateLimiter::limiter('mad-wf-decide') === null) {
            RateLimiter::for('mad-wf-decide', static fn (Request $request) => Limit::perMinute(30)->by('mad-wf-decide|' . $request->ip()));
        }

        $existing = Route::getRoutes();
        foreach ([['GET', 'show', 'mad.wf.decide'], ['POST', 'decide', 'mad.wf.decide.post']] as [$method, $action, $name]) {
            if (isset($existing->get($method)['wf/decide/{token}'])) {
                continue;
            }
            Route::match([$method], 'wf/decide/{token}', [$controller, $action])
                ->where('token', '[A-Za-z0-9]{20,128}')
                ->middleware(['web', 'throttle:mad-wf-decide'])
                ->name($name);
        }

        return true;
    }

    /**
     * Login pela API REST (fórum #169) — `/api/auth/*`
     * ({@see \App\Http\Controllers\Api\MadAuthController}).
     *
     * No `booted`, como os webhooks: o `routes/api.php` do projeto pode ser
     * substituído inteiro (Path override) e a rota sumiria junto. Regras:
     *
     *  - handshake: só registra com o controller do esqueleto E um
     *    `MadApiTenantMiddleware` que conheça o token de login
     *    (`LOGIN_TOKENS`) — um middleware antigo ou customizado trataria o
     *    token de login como manual, sem conferir a sessão;
     *  - `MAD_API_AUTH_ENABLED=0` (ou `mad.api.auth.enabled`) tira tudo do ar;
     *  - rota do PROJETO no mesmo método + endereço vence (a coleção do Laravel
     *    troca a anterior pela última com o mesmo endereço; por isso a
     *    conferência antes de registrar);
     *  - limitador nomeado `mad-api-auth`, por IP: `throttle_per_minute` (10)
     *    para login, código do 2FA e reenvio; o triplo para refresh e logout.
     *    O do app (`RateLimiter::for('mad-api-auth', …)`) vence;
     *  - grupo `api` (sem sessão, cookie nem CSRF); `me` passa pelo `mad.api`.
     *
     * Toda chave de config com padrão em linha: o `config/mad.php` do app pode
     * ser anterior ao recurso.
     */
    private function bootApiAuth(): void
    {
        $this->app->booted(static function (): void {
            self::registerApiAuthRoutes();
        });
    }

    /**
     * Registra as rotas do login pela API; false = handshake ou chave
     * desligada. Os dois nomes de classe só mudam no teste do handshake.
     */
    public static function registerApiAuthRoutes(
        string $controller = 'App\\Http\\Controllers\\Api\\MadAuthController',
        string $middleware = MadApiTenantMiddleware::class,
    ): bool {
        if (! class_exists($controller) || ! defined($middleware . '::LOGIN_TOKENS')) {
            return false;
        }

        $enabled = config('mad.api.auth.enabled');
        // config/mad.php anterior à chave: a do mad-defaults.php do pacote.
        if ($enabled === null) {
            $enabled = config('mad.api_auth_enabled', true);
        }
        if (! (filter_var($enabled, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false)) {
            return false;
        }

        if (RateLimiter::limiter('mad-api-auth') === null) {
            RateLimiter::for('mad-api-auth', static function (Request $request) {
                $perMinute = (int) config('mad.api.auth.throttle_per_minute', 10);
                $perMinute = $perMinute > 0 ? $perMinute : 10;
                $session = in_array((string) $request->route()?->getName(), [
                    'mad.api.auth.refresh', 'mad.api.auth.logout', 'mad.api.auth.logout_all',
                ], true);

                return Limit::perMinute($session ? $perMinute * 3 : $perMinute)
                    ->by('mad-api-auth|' . ($session ? 'session' : 'login') . '|' . $request->ip())
                    ->response(static function (Request $request, array $headers) {
                        $message = __('api_auth.too_many_attempts');

                        return response()->json([
                            'error' => 'too_many_attempts',
                            'message' => $message !== 'api_auth.too_many_attempts'
                                ? $message
                                : 'Muitas tentativas. Aguarde um pouco e tente de novo.',
                        ], 429, $headers + ['Cache-Control' => 'no-store']);
                    });
            });
        }

        $routes = [
            ['POST', 'api/auth/login', 'login', 'mad.api.auth.login'],
            ['POST', 'api/auth/login/mfa', 'loginMfa', 'mad.api.auth.login.mfa'],
            ['POST', 'api/auth/login/mfa/resend', 'mfaResend', 'mad.api.auth.login.mfa.resend'],
            ['POST', 'api/auth/refresh', 'refresh', 'mad.api.auth.refresh'],
            ['POST', 'api/auth/logout', 'logout', 'mad.api.auth.logout'],
            ['POST', 'api/auth/logout-all', 'logoutAll', 'mad.api.auth.logout_all'],
            ['GET', 'api/auth/me', 'me', 'mad.api.auth.me'],
        ];

        $existing = Route::getRoutes();
        foreach ($routes as [$method, $uri, $action, $name]) {
            if (isset($existing->get($method)[$uri])) {
                continue; // rota do projeto vence
            }

            Route::match([$method], $uri, [$controller, $action])
                ->middleware($action === 'me' ? ['api', 'mad.api'] : ['api', 'throttle:mad-api-auth'])
                ->name($name);
        }

        return true;
    }

    /**
     * Última e Status das tarefas do projeto na aba Agendamentos (fórum #300):
     * cada execução vai para `mad_sys_schedule_log`. Mesmo gancho do pause —
     * no CommandStarting dos comandos que rodam tarefa o Schedule já está
     * completo — e vale para o cron, o "Executar agendador" e o "Executar
     * agora". Detalhes em {@see \Mad\Service\ScheduleRunLog}.
     */
    private function bootScheduleRunLog(): void
    {
        Event::listen(CommandStarting::class, function ($event) {
            if (! in_array($event->command, \Mad\Service\ScheduleRunLog::COMMANDS, true)) {
                return;
            }
            try {
                \Mad\Service\ScheduleRunLog::decorate($this->app->make(Schedule::class));
            } catch (\Throwable $e) {
                // sem Schedule → nada a registrar
            }
        });
    }

    /**
     * Pause de tarefas agendadas (cron-respeitante). O Laravel NÃO tem pause nativo;
     * a Central de Comando pausa gravando em `mad_sys_schedule_override` (active=0).
     * Aqui adicionamos um ->skip() a CADA evento do Schedule consultando essa tabela
     * — então `schedule:run` (o cron) pula as pausadas DE VERDADE. O nome da tarefa =
     * o comando artisan (mesma extração da Central de Comando, p/ a chave casar).
     */
    private function bootSchedulePause(): void
    {
        // O Schedule do Laravel 11 carrega os eventos do routes/console.php LAZY
        // (defineConsoleSchedule, na resolução DENTRO do comando) — então boot()/
        // callAfterResolving veem 0 eventos. O hook certo é o CommandStarting dos
        // comandos de schedule: aí resolvemos o Schedule (a factory carrega os eventos)
        // e injetamos o ->skip; é o MESMO singleton que o comando usa em seguida.
        // SEM gate de console: precisa valer tanto pro CRON (CLI `schedule:run`) quanto
        // pro botão "Executar agendador" da Central (web → Artisan::call('schedule:run')).
        // O listener só age em comando de schedule, então não pesa no GET da aba.
        // Pausa = linha em mad_sys_schedule_override com active=0.
        Event::listen(CommandStarting::class, function ($event) {
            if (! in_array($event->command, ['schedule:run', 'schedule:work', 'schedule:test', 'schedule:list'], true)) {
                return;
            }
            try {
                $schedule = $this->app->make(Schedule::class);
                $conn = (string) (config('mad.schedule.connection') ?: 'iam');
                foreach ($schedule->events() as $sevent) {
                    $cmd = (string) ($sevent->command ?? '');
                    $name = preg_match('/\bartisan[\'"]?\s+(.+)$/s', $cmd, $m)
                        ? trim($m[1])
                        : (method_exists($sevent, 'getSummaryForDisplay') ? trim((string) $sevent->getSummaryForDisplay()) : trim($cmd));
                    if ($name === '') {
                        continue;
                    }
                    $sevent->skip(function () use ($conn, $name) {
                        try {
                            return DB::connection($conn)
                                ->table('mad_sys_schedule_override')
                                ->where('task_name', $name)->where('active', 0)->exists();
                        } catch (\Throwable $e) {
                            return false; // sem tabela/conn → não pausa (fail-open)
                        }
                    });
                }
            } catch (\Throwable $e) {
                // sem Schedule/console routes → nada a pausar
            }
        });
    }

    /**
     * Limite de envios de formulário às páginas do site (`throttle:site-post`
     * na rota POST de `MadRoutes::exposeSite()`): 20 por minuto por IP.
     *
     * Limitador NOMEADO pelo mesmo motivo do `site-lead`/`site-signup` do app:
     * o limite numérico (`throttle:N,M`) conta por origem sem olhar o endereço
     * e dividiria o contador com o contato e o cadastro do site.
     *
     * Só é declarado se o app não declarou o seu: o `booted` roda depois de
     * TODOS os providers (o AppServiceProvider inclusive), então quem quer
     * outro limite define `RateLimiter::for('site-post', …)` no app e vence.
     * Sem definição nenhuma a rota POST quebraria — o Laravel recusa
     * limitador inexistente.
     */
    private function bootSitePostLimiter(): void
    {
        $this->app->booted(static function (): void {
            if (RateLimiter::limiter('site-post') !== null) {
                return;
            }

            RateLimiter::for('site-post', static fn (Request $request) => Limit::perMinute(20)
                ->by('site-post|' . $request->ip()));
        });
    }

    /**
     * Driver REST — endpoint serviço-a-serviço que o MadBuilder Database Manager
     * usa p/ operar o banco do app gerado sem abrir porta/VPN. Fail-closed:
     * as rotas só existem com mad.rest_driver.enabled (env MAD_REST_DRIVER_ENABLED).
     * Autenticação 100% HMAC (RestDriverHmac), sem sessão — rate-limit por chave.
     */
    private function bootRestDriver(): void
    {
        RateLimiter::for('mad-rest-driver', function (Request $request) {
            $keyId = (string) $request->header(RestDriverSigner::HEADER_KEY, $request->ip());

            return Limit::perMinute(RestDriver::rateLimit())->by('mad-rd:'.$keyId);
        });

        if (! RestDriver::enabled()) {
            return;
        }

        RestDriver::registerRoutes();
    }

    /**
     * MadTrace (erros + APM) — install o mais cedo possível dentro do ciclo
     * de providers. NÃO registra set_error_handler/set_exception_handler: o
     * HandleExceptions do Laravel é dono deles (exceptions chegam via
     * reportable(), wired em bootTrace; fatais via shutdown handler próprio).
     */
    private function registerTrace(): void
    {
        if (! class_exists('MadTrace')) {
            return;
        }

        $cfg = (array) config('mad.trace', []);
        if (empty($cfg['enabled'])) {
            return;
        }
        unset($cfg['enabled'], $cfg['db_listen'], $cfg['sql_log']);

        \MadTrace::install($cfg);
    }

    /**
     * Registra resolvers/connectors dos drivers fora do core do Illuminate
     * (Oracle via yajra/laravel-oci8, Firebird via harrygulliford/laravel-firebird).
     * Guard por class_exists: sem o pacote é no-op — os drivers nativos
     * (sqlite/mysql/pgsql/sqlsrv) seguem normalmente. Registra no container do
     * app para que uma conexão com dbinfo oracle/firebird resolva via
     * DB::connection() nativo.
     *
     * pgsql ganha a MadPostgresConnection (bool/int sob PgBouncer — ver a
     * classe). Só se o app não tiver registrado resolver próprio.
     */
    /**
     * Migrator do app (fórum #336): revisão `_rNNN` pendente e superada não
     * trava o migrate — ver MadMigrator. Os caminhos já registrados
     * (loadMigrationsFrom de outros pacotes) passam para o novo.
     */
    /**
     * `php artisan migrate --allow-destructive` (decisão do dono, 24/11/2026):
     * o `migrate` do app passa a ser o MadMigrateCommand, com a opção a mais.
     */
    private function registerDestructiveMigrate(): void
    {
        $this->app->extend(\Illuminate\Database\Console\Migrations\MigrateCommand::class, function ($command, $app) {
            if ($command instanceof \Mad\Console\MadMigrateCommand) {
                return $command;
            }

            return new \Mad\Console\MadMigrateCommand($app['migrator'], $app[\Illuminate\Contracts\Events\Dispatcher::class]);
        });

        // `view:clear` (e o `optimize:clear`) limpam também o cache do MadBlade (fórum #407).
        $this->app->extend(\Illuminate\Foundation\Console\ViewClearCommand::class, function ($command, $app) {
            return $command instanceof \Mad\Console\MadViewClearCommand
                ? $command
                : new \Mad\Console\MadViewClearCommand($app['files']);
        });

        // `view:cache` (e o `optimize`) compilam as telas do MadBlade com o compilador
        // dele: o do Laravel parava em `<x-page-header>` e derrubava o `optimize`.
        $this->app->extend(\Illuminate\Foundation\Console\ViewCacheCommand::class, function ($command) {
            return $command instanceof \Mad\Console\MadViewCacheCommand
                ? $command
                : new \Mad\Console\MadViewCacheCommand();
        });

        // `route:cache` (e o `optimize`) guardam também o mapa de endereços e a
        // herança de permissão, que só existem quando os arquivos de rota rodam.
        $this->app->extend(\Illuminate\Foundation\Console\RouteCacheCommand::class, function ($command, $app) {
            return $command instanceof \Mad\Console\MadRouteCacheCommand
                ? $command
                : new \Mad\Console\MadRouteCacheCommand($app['files']);
        });

        // Limpar o cache das telas não derruba quem está usando o app (fórum #479).
        // O motor do MadBlade é montado lá; aqui, o das views do Laravel, com o
        // mesmo gancho de fim de pedido. Pacote que troca o motor depois continua valendo.
        $this->app->extend('view.engine.resolver', function ($resolver) {
            $resolver->register('blade', static function () {
                $app = \Illuminate\Container\Container::getInstance();
                $engine = new \Mad\View\MadCompilerEngine($app->make('blade.compiler'), $app->make('files'));
                $app->terminating(static function () use ($engine) {
                    $engine->forgetCompiledOrNotExpired();
                });

                return $engine;
            });

            return $resolver;
        });
    }

    private function registerMigrator(): void
    {
        $this->app->extend('migrator', function ($migrator, $app) {
            if ($migrator instanceof \Mad\Database\MadMigrator) {
                return $migrator;
            }
            $mad = new \Mad\Database\MadMigrator($app['migration.repository'], $app['db'], $app['files'], $app['events']);
            foreach ($migrator->paths() as $path) {
                $mad->path($path);
            }

            return $mad;
        });
    }

    private function registerDatabaseDrivers(): void
    {
        if (Connection::getResolver('pgsql') === null) {
            Connection::resolverFor('pgsql', function ($connection, $database, $prefix, $config) {
                return new MadPostgresConnection($connection, $database, $prefix, $config);
            });
        }

        if (class_exists('Yajra\\Oci8\\Oci8Connection')
            && class_exists('Yajra\\Oci8\\Connectors\\OracleConnector')) {
            Connection::resolverFor('oracle', function ($connection, $database, $prefix, $config) {
                return new Oci8Connection($connection, $database, $prefix, $config);
            });
            $this->app->bind('db.connector.oracle', fn () => new OracleConnector);
        }

        if (class_exists('HarryGulliford\\Firebird\\FirebirdConnection')
            && class_exists('HarryGulliford\\Firebird\\Connectors\\FirebirdConnector')) {
            Connection::resolverFor('firebird', function ($connection, $database, $prefix, $config) {
                return new FirebirdConnection($connection, $database, $prefix, $config);
            });
            $this->app->bind('db.connector.firebird', fn () => new FirebirdConnector);
        }
    }

    /**
     * `mad.shared_connections` (MAD_DB_SHARED_CONNECTIONS, desligada por
     * padrão): as conexões do config que são o mesmo banco usam uma conexão só
     * com o servidor. Ver {@see \Mad\Database\MadDatabaseManager}.
     */
    private function registerSharedConnections(): void
    {
        if (! config('mad.shared_connections')) {
            return;
        }

        foreach (['mysql' => \Mad\Database\MadMySqlConnection::class, 'mariadb' => \Mad\Database\MadMariaDbConnection::class] as $driver => $class) {
            if (Connection::getResolver($driver) === null) {
                Connection::resolverFor($driver, static fn ($pdo, $database, $prefix, $config) => new $class($pdo, $database, $prefix, $config));
            }
        }

        // Lido já, antes de qualquer boot: a conexão que uma empresa trocar
        // depois deixa de ser igual à daqui e fica de fora.
        $declared = (array) config('database.connections');
        $this->app->extend('db', static fn ($db, $app) => $db::class === \Illuminate\Database\DatabaseManager::class
            ? new \Mad\Database\MadDatabaseManager($app, $app['db.factory'], $declared)
            : $db);
    }

    /**
     * App numa subpasta (fórum #232): `redirect()`/`url()` com um caminho de
     * tela que já traz a base (MadRoutes::loginUrl/urlFor) não repete a pasta.
     * Ver RoutingDriver::withoutRepeatedBase. `route()` não passa por aqui (o
     * caminho da rota nunca tem a base). Mantém um formatador que já existia.
     */
    private function bootSubfolderUrls(): void
    {
        $url = $this->app['url'];
        if (! $url instanceof \Illuminate\Routing\UrlGenerator) {
            return;
        }

        $previous = $url->pathFormatter();
        $url->formatPathUsing(function ($path, $route = null) use ($previous) {
            $path = $previous($path, $route);
            if ($route !== null) {
                return $path;
            }

            $generator = app('url');

            return \Mad\Routing\RoutingDriver::withoutRepeatedBase(
                (string) $path,
                $generator->formatRoot($generator->formatScheme())
            );
        });
    }

    /** PATH = raiz do app (BACKLOG F1-06: migrar call sites pra base_path()). */
    private function bootPaths(): void
    {
        if (! defined('PATH')) {
            define('PATH', base_path());
        }
    }

    private function bootBlade(): void
    {
        MadBlade::configure([
            'views' => resource_path('views'),
            'cache' => storage_path('framework/mad-blade'),
        ]);

        // Fim de cada requisição: o blade volta a ter a data conferida, como
        // as views do Laravel (ViewServiceProvider). Registrado no boot: o
        // Octane clona este app a cada requisição e o clone leva o gancho.
        // Sem isto, num worker longo o blade alterado saía velho (fw#668).
        $this->app->terminating(static fn () => MadBlade::forgetCompiledOrNotExpired());

        // Fim de cada requisição: camada de `<mad-map-layer>` que ficou sem mapa
        // (tag fora de um `<mad-map>`, ou tela que deu erro antes de o mapa
        // recolhê-la) não espera pelo mapa da requisição seguinte do worker.
        $this->app->terminating(static fn () => \Mad\Chart\MadMap::takeLayers());

        // Worker de fila não passa pelo fim de requisição: cada job começa sem
        // camada herdada do anterior. Job síncrono roda no meio da própria tela
        // e não mexe nas camadas que ela está montando.
        Event::listen(JobProcessing::class, static function (JobProcessing $e): void {
            if ($e->connectionName !== 'sync') {
                \Mad\Chart\MadMap::takeLayers();
            }
        });

        $this->forgetPreferencesBetweenJobs();

        BladeDirectives::register();
        Site\BladeDirectives::register();
    }

    /**
     * O que os serviços do APP guardam das Preferências num `static` (opções do
     * app, limites de login, política de senha): no processo da fila, a opção
     * mudada só valia quando ele reiniciasse. São os três que o Salvar da tela já
     * limpa. O arquivo é do app e o "Atualizar framework" não o troca; a limpeza
     * daqui chega a quem já publicou.
     *
     * Job síncrono roda no meio do pedido, que segue com o que já leu. O serviço
     * pode não existir (app antigo) ou ter sido mudado pelo cliente: na dúvida,
     * não mexe, um não atrapalha o outro, e nada disto derruba o job.
     */
    private function forgetPreferencesBetweenJobs(): void
    {
        $forget = static function (): void {
            foreach (['AppConfigService', 'SecuritySettings', 'PasswordPolicyService'] as $service) {
                $flush = ['App\\Service\\Iam\\' . $service, 'flush'];
                try {
                    // Classe ainda não carregada neste processo não guardou nada.
                    if (class_exists($flush[0], false) && is_callable($flush)) {
                        $flush();
                    }
                } catch (\Throwable) {
                    // serviço alterado no app: fica como estava antes desta limpeza
                }
            }
        };

        $this->app->terminating($forget);
        Event::listen(JobProcessing::class, static function (JobProcessing $e) use ($forget): void {
            if (! $e->job instanceof SyncJob) {
                $forget();
            }
        });
    }

    private function bootDatabase(): void
    {
        $this->ensureSqliteDatabases();
    }

    /**
     * Id de correlação por transação (Mad\Http\TransactionId) via eventos
     * NATIVOS do Illuminate — substitui o getUniqId() do helper de transação legado.
     * Sempre ligado (independe de mad.trace): o ChangeLogService usa o id p/
     * agrupar diffs da mesma transação na coluna transaction_id. Push/pop são
     * balanceados (cada beginTransaction casa com commit OU rollback, inclusive
     * SAVEPOINTs aninhados).
     */
    private function bootTransactionCorrelation(): void
    {
        Event::listen(TransactionBeginning::class, fn () => TransactionId::push());
        // O aviso às conexões que dividem a transação não tem um início em par.
        $pop = static function (TransactionCommitted|TransactionRolledBack $e): void {
            if (! \Mad\Database\PhysicalConnection::isAnnouncement($e->connection)) {
                TransactionId::pop();
            }
        };
        Event::listen(TransactionCommitted::class, $pop);
        Event::listen(TransactionRolledBack::class, $pop);
    }

    /** Consumo por passo do chat de IA: um ouvinte só, a soma é por turno. */
    private function bootAiTurnUsage(): void
    {
        Event::listen(\Laravel\Ai\Events\StepCompleted::class, static fn (\Laravel\Ai\Events\StepCompleted $e) => \Mad\Ai\AiTurnUsage::add($e));
    }

    /**
     * Todo agente do laravel/ai (o do framework e os do aplicativo) roda com o
     * AgentToolLoop. O pacote cria o laço dentro do provedor, fora do container,
     * e avisa logo antes de usá-lo: é nesse aviso que ele é trocado, em qualquer
     * provedor e a cada execução. Laço posto pelo próprio aplicativo fica.
     */
    private function bootAiToolLoop(): void
    {
        $package = \Laravel\Ai\Gateway\TextGenerationLoop::class;
        if (! method_exists($package, 'failedToolResult')) {
            return; // laravel/ai antigo: a falha da ferramenta encerra a conversa
        }

        $install = static function (\Laravel\Ai\Events\PromptingAgent $e) use ($package): void {
            $provider = $e->prompt->provider;
            if (! property_exists($provider, 'textGenerationLoop')
                || ! in_array($provider->textGenerationLoop()::class, [$package, \Mad\Ai\AgentToolLoop::class], true)) {
                return;
            }
            (function (): void {
                $this->textGenerationLoop = new \Mad\Ai\AgentToolLoop($this->textGateway());
            })->call($provider);
        };
        Event::listen(\Laravel\Ai\Events\PromptingAgent::class, $install);
        Event::listen(\Laravel\Ai\Events\StreamingAgent::class, $install);
    }

    /**
     * Garante que o arquivo sqlite de cada conexão MAD exista antes do primeiro
     * connect. O SQLiteConnector nativo do Laravel lança
     * SQLiteDatabaseDoesNotExistException quando o arquivo não existe — o caminho
     * legado criava o arquivo sob demanda (touch). Sem isto, um clone novo / CI
     * (mad.sqlite é gitignored) quebra em qualquer query MAD.
     * Best-effort: se o FS for read-only, o connect adiante dá o erro claro do
     * próprio Laravel. ':memory:' e conexões não-sqlite são ignoradas.
     */
    private function ensureSqliteDatabases(): void
    {
        foreach ((array) config('mad.app_connections', []) as $name) {
            $cfg = config("database.connections.{$name}");
            if (! is_array($cfg) || ($cfg['driver'] ?? null) !== 'sqlite') {
                continue;
            }
            $path = (string) ($cfg['database'] ?? '');
            if ($path === '' || str_contains($path, ':memory:') || is_file($path)) {
                continue;
            }
            $dir = dirname($path);
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            if (is_dir($dir) && is_writable($dir)) {
                @touch($path);
            }
        }
    }

    private function bootTranslators(): void
    {
        $ini = AppConfig::get();
        $lang = $ini['general']['language'] ?? 'pt';

        MadLang::setLocale($lang);
        if (! defined('LANG')) {
            define('LANG', $lang);
        }

        // Textos de interface do JS (combos, upload, avisos) no idioma do app:
        // fora do pt-BR, toda página HTML ganha `window.MAD_I18N` no <head>.
        // Em pt-BR nada é injetado (o JS já traz o texto pt-BR).
        if ($this->app->bound(\Illuminate\Contracts\Http\Kernel::class)) {
            $kernel = $this->app->make(\Illuminate\Contracts\Http\Kernel::class);
            if (method_exists($kernel, 'pushMiddleware')) {
                $kernel->pushMiddleware(\Mad\Http\Middleware\InjectMadI18n::class);
            }
        }
    }

    /** Endpoint reativo do MadWire — mesmo path do RoutingDriver::wireEndpoint(). */
    private function bootRoutes(): void
    {
        // Aliases pros middlewares do framework (usáveis como 'mad.auth' etc).
        $router = $this->app['router'];
        $router->aliasMiddleware('mad.auth', MadAuthenticate::class);
        $router->aliasMiddleware('mad.permission', MadProgramPermission::class);
        // Sessão só de leitura: rota que lê a sessão mas não pode gravá-la por
        // cima de uma requisição paralela (pontes do /broadcasting/auth*).
        $router->aliasMiddleware('mad.session.readonly', \Mad\Http\Middleware\MadReadOnlySession::class);
        // API pública stateless: auth por token Bearer + escopo tenant/unit num
        // passo só (classe app-level, como os models IAM que BelongsToTenant referencia).
        $router->aliasMiddleware('mad.api', MadApiTenantMiddleware::class);

        // Wire: só Auth (com passe anônimo pra classes públicas via mad_state);
        // permissão de AÇÃO é checada no controller (canAccessWire).
        Route::middleware(['web', 'mad.auth'])
            ->post('/app/_mad-wire', [MadAppController::class, 'wire'])
            ->name('mad.wire');

        // ── Site público ────────────────────────────────────────────────────
        // Canal reativo das páginas públicas: SEM login (o visitante não tem
        // sessão) e com porteiro próprio no controller — só página de site e só
        // as ações que ela declarou como públicas. O limite de requisições é a
        // primeira contenção: é o único POST anônimo do sistema.
        Route::middleware(['web', 'throttle:60,1'])
            ->post('/public/_mad-wire', [\Mad\Site\MadSiteWireController::class, 'handle'])
            ->name('mad.site.wire');

        // Mapa do site e instruções para buscadores. Vêm como ROTA (e não como
        // arquivo em public/) porque precisam refletir as páginas publicadas —
        // um arquivo estático é servido antes de o sistema ser consultado e
        // ficaria sempre desatualizado.
        Route::middleware(['web'])
            ->get('/sitemap.xml', \Mad\Site\SiteSitemapController::class)
            ->name('mad.site.sitemap');

        Route::middleware(['web'])
            ->get('/robots.txt', \Mad\Site\SiteRobotsController::class)
            ->name('mad.site.robots');

        // Download de uploads (substitui o download.php legado) — os campos
        // de arquivo geram URLs via mad_download_url(). Validação de path no controller.
        // 'signed:relative' torna a URL infalsificável e não-enumerável: o
        // usuário só recebe URLs assinadas dos arquivos que a página que ele pode
        // ver renderiza — não consegue forjar URL pro path de outro usuário/tenant
        // (fecha o IDOR cross-tenant). Assinatura relativa = host-agnóstica.
        Route::middleware(['web', 'mad.auth', 'signed:relative'])
            ->get('/app/_mad-download', MadDownloadController::class)
            ->name('mad.download');

        // Download de BLOB base64 do banco (campos storage="db"). model+col
        // validados contra config('mad.blob_downloads') no controller.
        Route::middleware(['web', 'mad.auth'])
            ->get('/app/_mad-blob', MadBlobDownloadController::class)
            ->name('mad.blob');

        // Arquivo guardado numa coluna do registro (campo com storage="db"):
        // endereço assinado, conferido e lido do banco a cada pedido.
        Route::middleware(['web', 'mad.auth', 'signed:relative'])
            ->get('/app/_mad-db-file', \Mad\Http\Controllers\MadDbFileController::class)
            ->name('mad.db-file');

        // Arquivo PÚBLICO de upload (campo com `public`, #244): sem login e
        // fora do `web` (sem sessão/cookie — cacheável). Só `_public/…` com
        // HMAC válido; o controller recusa (404) todo o resto.
        Route::get('/arquivos/{path}', \Mad\Http\Controllers\MadPublicFileController::class)
            ->where('path', '_public/.+')
            ->name('mad.public-file');

        // Canais ao vivo (Reverb): a autorização de vários num pedido só. Quem
        // decide cada canal é a rota `/broadcasting/auth*` dele (do app).
        Route::middleware(['web', 'mad.auth', 'mad.session.readonly'])
            ->post('/broadcasting/auth-batch', \Mad\Http\Controllers\BroadcastAuthBatchController::class)
            ->name('mad.broadcasting.batch');

        // Download dos exports da grade (CSV/XLSX/PDF). Arquivo fora do público,
        // servido só logado; 410 Gone quando já foi purgado (mad:grid:purge-exports).
        Route::middleware(['web', 'mad.auth'])
            ->get('/app/_mad-grid-export', GridExportDownloadController::class)
            ->name('mad.grid.export');
    }

    /**
     * Wiring Laravel do MadTrace: boot real, exceptions (reportable), nome
     * de rota, bridge DB::listen (Eloquent/DB facade) e eventos de fila e
     * scheduler. Tudo no-op quando o install não rodou (trace.enabled=false).
     * Os corpos não precisam de try/catch: a API do MadTrace nunca lança.
     */
    private function bootTrace(): void
    {
        if (! class_exists('MadTrace') || empty(config('mad.trace.enabled'))) {
            return;
        }

        // boot_ms = bootstrap real do Laravel (re-stampa o fim do boot)
        $this->app->booted(fn () => \MadTrace::markBootEnd());

        // Exceptions: HandleExceptions já reporta tudo (inclusive FatalError)
        // pelo ExceptionHandler — pendura o capture lá. Dedup de fatal contra
        // o shutdown handler acontece dentro do MadTrace (file:line).
        $handler = $this->app->make(ExceptionHandler::class);
        if (method_exists($handler, 'reportable')) {
            $handler->reportable(fn (\Throwable $e) => \MadTrace::captureException($e));
        }

        // Nome da transação APM pra rotas Laravel. Requests do MadWire são
        // refinadas DEPOIS pelo MadComponentHandler ("Classe::ação") — last
        // write wins, ordem correta.
        Event::listen(RouteMatched::class, function (RouteMatched $e) {
            \MadTrace::setTransactionName($e->route->getName() ?: $e->route->getActionName());
            \MadTrace::setTransactionType($e->request->is('api/*') ? 'rest' : 'web');
        });

        // Bridge Eloquent/DB facade → APM + coleta p/ modal de debug. TODAS as
        // conexões são nativas, então QueryExecuted de qualquer
        // conexão (inclusive as MAD) chega aqui. Dispara pós-exec → tempo real.
        if (config('mad.trace.db_listen', true)) {
            DB::listen(function (QueryExecuted $q) {
                // banco 'log' fora do bridge — não auto-instrumenta o próprio log.
                if (($q->connectionName ?? '') === 'log') {
                    return;
                }
                if (\MadTrace::apmActive()) {
                    \MadTrace::recordQuery($q->sql, $q->connectionName, (float) $q->time);
                }
                MadSqlCollector::recordTimed($q->sql, $q->connectionName, (float) $q->time);
            });
        }

        // Fila (port do MadQueueWorker legado — aqui o worker é o artisan
        // queue:work nativo, os eventos são os mesmos).
        Event::listen(JobProcessing::class, function (JobProcessing $e) {
            if (! \MadTrace::performanceEnabled()) {
                return;
            }
            \MadTrace::beginJob($e->job->resolveName(), [
                'queue' => $e->job->getQueue() ?: 'default',
                'attempts' => $e->job->attempts(),
            ]);
        });
        Event::listen(JobProcessed::class, fn () => \MadTrace::endJob('ok'));
        Event::listen(JobExceptionOccurred::class, fn (JobExceptionOccurred $e) => \MadTrace::endJob('failed', $e->exception));

        // Scheduler — trace por task (tipo job, queue=scheduler). O registro em
        // mad_sys_schedule_log (Última/Status da Central) é do ScheduleRunLog.
        Event::listen(ScheduledTaskStarting::class, function (ScheduledTaskStarting $e) {
            if (! \MadTrace::performanceEnabled()) {
                return;
            }
            \MadTrace::beginJob($e->task->command ?: ($e->task->description ?: 'scheduled-task'), [
                'queue' => 'scheduler',
            ]);
        });
        Event::listen(ScheduledTaskFinished::class, fn () => \MadTrace::endJob('ok'));
        Event::listen(ScheduledTaskFailed::class, fn (ScheduledTaskFailed $e) => \MadTrace::endJob('failed', $e->exception));
    }

    /**
     * Log de SQL, separado do MadTrace (`MAD_SQL_LOG`, opção **Log de SQL** em
     * Propriedades do projeto → Logs no Studio). Até o 5.276.4 o gravador
     * morava no boot do MadTrace e só rodava com `MADTRACE_ENABLED=true`: para
     * ligar o log era preciso ligar o MadTrace junto (fórum #254).
     *
     * A condição é lida a cada instrução, não no boot: é uma leitura de
     * config por query, e quem liga a chave em tempo de execução é atendido.
     * O banco `log` fica de fora para o log não registrar a si mesmo.
     */
    private function bootSqlLog(): void
    {
        DB::listen(function (QueryExecuted $q) {
            if (($q->connectionName ?? '') !== 'log' && self::sqlLogEnabled()) {
                self::writeSqlLog($q);
            }
        });
    }

    /**
     * `MAD_SQL_LOG` liga sozinho. O caminho antigo (`MADTRACE_SQL_LOG`) vale
     * como sempre valeu: só com o MadTrace ligado e o `MADTRACE_DB_LISTEN` em
     * pé. Assim o app que já gravava continua gravando, e nenhum app começa a
     * gravar sem pedir.
     */
    private static function sqlLogEnabled(): bool
    {
        return (bool) config('mad.sql_log.enabled', false)
            || (config('mad.trace.sql_log', false)
                && config('mad.trace.enabled', false)
                && config('mad.trace.db_listen', true)
                && class_exists('MadTrace'));
    }

    /**
     * Log SQL persistente opt-in ({@see sqlLogEnabled()}). Substitui o antigo slog
     * (SqlLogService/DebugLogger plugados em Transaction) por um writer nativo
     * no DB::listen global. Grava só DML (INSERT/UPDATE/DELETE) em
     * App\Models\Log\Sql (conexão 'log'), com SQL literal e id de correlação
     * por transação. Best-effort: nunca derruba a query que está sendo logada.
     *
     * Segredos ({@see \Mad\Security\SqlLogMasker}): instrução sobre tabela de
     * credencial/privada (ProtectedData) não é gravada; nas demais, o valor de
     * coluna de senha/token/segredo sai mascarado. Até o 5.97.0 trocar a senha
     * gravava o hash e ligar o 2FA gravava o segredo em texto.
     */
    private static function writeSqlLog(QueryExecuted $q): void
    {
        try {
            $type = strtoupper(substr(ltrim($q->sql), 0, 6));
            if (! in_array($type, ['INSERT', 'UPDATE', 'DELETE'], true)) {
                return;
            }

            $sqlCommand = \Mad\Security\SqlLogMasker::rawSqlFor($q);
            if ($sqlCommand === null) {
                return;
            }

            $driver = $q->connection->getDriverName();
            $date_mask = in_array($driver, ['sqlsrv', 'dblib'], true) ? 'Ymd H:i:s' : 'Y-m-d H:i:s';

            Sql::create([
                'logdate' => date($date_mask),
                'log_year' => date('Y'),
                'log_month' => date('m'),
                'log_day' => date('d'),
                'login' => session('login'),
                'database_name' => $q->connectionName,
                'sql_command' => $sqlCommand,
                'statement_type' => $type,
                'access_ip' => $_SERVER['REMOTE_ADDR'] ?? null,
                'transaction_id' => TransactionId::get(),
                'log_trace' => (new \Exception)->getTraceAsString(),
                'session_id' => session()->getId(),
                'class_name' => $_REQUEST['class'] ?? '',
                'php_sapi' => php_sapi_name(),
                'request_id' => RequestId::get(),
            ]);
        } catch (\Throwable $e) {
            // log nunca pode derrubar a query
        }
    }

    private function bootPublishing(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        // Mapa fonte→servido (mesmo do composer mad:sync). vendor:publish publica
        // SÓ o grupo 'package' (fonte em packages/); 'served_copies' é app-level
        // (fonte na raiz app/lib) e fica a cargo exclusivo do mad:sync.
        // O mapa mora no próprio pacote: vale instalado por path repo
        // (packages/mad-framework) ou pelo Packagist (vendor/madbuilder/framework).
        $this->publishes(\Mad\Support\MadPublicAssets::packageMap(base_path(), dirname(__DIR__, 2)), 'mad-assets');
    }

    /**
     * Cópias servidas (public/) do CSS/JS do framework em dia com o pacote: o
     * card "Mad Framework" atualiza só o vendor/, e sem isto o app em servidor
     * próprio seguia servindo o CSS/JS da instalação (fórum #242). No console
     * não roda: o composer já sincroniza no post-autoload-dump, e teste e fila
     * não escrevem em public/.
     */
    private function bootPublicAssets(): void
    {
        if ($this->app->runningInConsole()) {
            return;
        }

        try {
            $r = \Mad\Support\MadPublicAssets::ensureFresh(
                base_path(),
                dirname(__DIR__, 2),
                \Mad\Support\MadFramework::version(),
                storage_path('framework/mad-assets.version'),
            );
            if ($r['failed'] !== []) {
                \Illuminate\Support\Facades\Log::warning(
                    '[mad] CSS/JS do framework não atualizados em public/ (sem permissão de escrita?). '
                    .'Rode na pasta do app: php artisan vendor:publish --tag=mad-assets --force',
                    ['arquivos' => $r['failed']]
                );
            }
        } catch (\Throwable $e) {
            // Nunca derruba o request por causa de cópia de asset.
            \Illuminate\Support\Facades\Log::warning('[mad] falha ao atualizar o CSS/JS do framework em public/: '.$e->getMessage());
        }
    }
}
