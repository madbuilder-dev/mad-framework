<?php

namespace Mad\Grid;

use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Mad\Component\MadRenderContext;
use Mad\View\MadBlade;

/**
 * Abre a tela de dentro da linha expansível, uma vez por linha da página, só
 * para saber QUAL consulta ela faria (fórum #659).
 *
 * É a abertura de verdade — boot, mount com os parâmetros da linha, a view até a
 * listagem — porque só ela conhece os filtros da tela. O que muda: a consulta da
 * listagem é entregue aqui em vez de executada, o HTML é descartado, nada pode
 * gravar ({@see RowCountGuard}) e tudo o que a abertura mexeu volta ao que era.
 *
 * O isolamento é o do Octane: a tela roda sobre uma cópia do container, com
 * cópias da sessão, do usuário, dos cookies em fila, dos ouvintes de evento e do
 * cache; o app de fora não vê o que mudou nelas.
 *
 * @internal
 */
final class RowCountProbe
{
    private static ?self $on = null;

    /**
     * Estado por requisição guardado em propriedade estática: a tela de dentro
     * começa do zero (`true`) ou vê o valor de fora (`false`), e no fim volta o
     * de fora.
     */
    private const STATICS = [
        \Mad\Form\MadFormRegistry::class     => true,
        MadRenderContext::class              => true,
        \Mad\Ui\MadAction::class             => true,
        \Mad\Http\MadRequest::class          => true,
        \Mad\Grid\MadGridSelection::class    => true,
        \Mad\Database\UnitContext::class     => false,
        \Mad\Database\TenantContext::class   => false,
        \Mad\I18n\MadLang::class             => false,
        \Mad\Ui\MadToastPosition::class      => false,
        \Mad\Ui\MadMessage::class            => false,
        \Mad\Ui\MadUserError::class          => false,
        \Mad\Util\MadDumpModal::class        => false,
        \Mad\Chart\MadMap::class             => false,
        \Mad\Chart\MadHeatmap::class         => false,
        \Mad\Site\MadSiteAssets::class       => false,
        \Mad\Http\CurrentControl::class      => false,
        Facade::class                        => false,
    ];

    private ?MadDataGrid $screen = null;

    private ?Builder $query = null;

    private ?int $max = null;

    private bool $drawn = false;

    private RowCountGuard $guard;

    private RowCountState $state;

    private ?RowCountCache $cache = null;

    /**
     * Memória que o framework guarda por requisição (colunas da tabela, escopo de
     * dados). Uma só para a página: a primeira linha lê, as outras aproveitam.
     */
    private const SCOPED = [
        \Mad\Database\DataScope::class     => 'MEMO_BINDING',
        \Mad\Database\AdminScope::class    => 'STRICT_BINDING',
        \Mad\Database\StoredRoutine::class => 'CACHE',
        \Mad\Support\MadCache::class       => 'MEMORY',
    ];

    /** @var array<string, object> */
    private array $scoped = [];

    /** @var array<string, mixed> leituras do framework que não mudam de uma linha para outra */
    private array $memo = [];

    /** @var array<string, true> arquivos de view abertos */
    private array $views = [];

    /**
     * @param class-string<MadDataGrid> $class
     * @param string                    $embed modo do cabeçalho com que a tela abre na linha (X-Mad-Embed)
     */
    public function __construct(private readonly string $class, private readonly string $embed)
    {
        $this->state = new RowCountState($class);
    }

    /** A contagem em andamento, ou null. */
    public static function active(): ?self
    {
        return self::$on;
    }

    /**
     * A consulta que a tela de dentro faria em cada linha; null = a tela recusou
     * abrir para ela.
     *
     * @param array<array-key, array<string, string>> $params por linha
     * @param float                                   $limit  segundos para a página toda
     * @return array<array-key, Builder|null>
     */
    public function queries(array $params, float $limit): array
    {
        $deadline    = microtime(true) + $limit;
        $this->guard = RowCountGuard::start();
        self::$on    = $this;
        try {
            $out = [];
            foreach ($params as $row => $sent) {
                if (microtime(true) > $deadline) {
                    throw new RowCountRefused('tempo esgotado');
                }
                $out[$row] = $this->open($sent);
                $this->guard->mayRead = false;
            }
            // Linha sozinha (o número refeito, a linha salva): só ela não diria
            // se a abertura consulta o banco a cada linha, e ganharia um número
            // que a página cheia não dá. A segunda abertura responde.
            if (count($params) === 1) {
                $this->open(reset($params));
            }

            return $out;
        } finally {
            self::$on = null;
            $this->guard->stop();
        }
    }

    /** @return list<string> arquivos de view que a tela abriu */
    public function views(): array
    {
        return array_keys($this->views);
    }

    public function sawView(string $file): void
    {
        $this->views[$file] = true;
    }

    /** Leitura do framework que vale para a página toda (o filtro padrão do usuário). */
    public function once(string $key, \Closure $read): mixed
    {
        if (!array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $read();
        }

        return $this->memo[$key];
    }

    public function refuse(string $rule, bool $lasting = false): never
    {
        $this->guard->refuse($rule, $lasting);
    }

    /** É a listagem que está sendo contada (e não outra grade dentro dela)? */
    public function isScreen(MadDataGrid $grid): bool
    {
        return $grid === $this->screen;
    }

    /** A listagem ia carregar: fica com a consulta dela. null = ela não carregou nada. */
    public function capture(?Builder $query, ?int $max = null): void
    {
        $this->query = $query;
        $this->max   = $max;
    }

    /** A listagem ia ser desenhada: a consulta capturada é a do que apareceria. */
    public function drawn(): void
    {
        $this->drawn = true;
    }

    /** Sem paginação, acima deste total a tela pediria um filtro em vez de listar. */
    public function max(): ?int
    {
        return $this->max;
    }

    /** Uma abertura, do começo ao fim, sem deixar rastro. */
    private function open(array $params): ?Builder
    {
        $this->query = null;
        $this->drawn = false;
        $refused     = false;
        $this->isolated($params, function () use ($params, &$refused): void {
            $screen = null;
            try {
                $screen = $this->screen = new ($this->class)();
                $screen->_openDiscarded($params);
            } catch (\Throwable $e) {
                for ($cause = $e; $cause instanceof \Illuminate\View\ViewException && $cause->getPrevious(); ) {
                    $cause = $cause->getPrevious();
                }
                if ($cause instanceof RowCountDone) {
                    return;
                }
                // "Registro não encontrado", sem acesso, abort(): só esta linha
                // fica sem número, e o motivo não sai daqui.
                if ($cause instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                    || $cause instanceof \Illuminate\Http\Exceptions\HttpResponseException
                    || $cause instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
                    || $cause instanceof \Illuminate\Auth\Access\AuthorizationException
                    || $cause instanceof \Illuminate\Validation\ValidationException) {
                    $refused = true;

                    return;
                }
                $this->guard->refused ??= $cause instanceof RowCountRefused
                    ? $cause
                    : new RowCountRefused('a abertura da tela falhou');
            } finally {
                // O HTML desta montagem não vai para o navegador: os
                // formulários da tela tratam o render como descartado.
                $screen?->_renderDiscarded([]);
            }
        });
        $this->screen = null;
        if ($this->guard->refused !== null) {
            throw $this->guard->refused;
        }

        if ($refused) {
            return null;
        }
        if (!$this->drawn || $this->query === null) {
            throw new RowCountRefused('a tela não mostra a listagem dela');
        }

        return $this->query;
    }

    private function isolated(array $params, \Closure $fn): void
    {
        $app   = Container::getInstance();
        $undo  = [];
        $level = ob_get_level();
        try {
            $undo[] = $this->keepGlobals($params);
            $undo[] = $this->keepConfig($app);
            $undo[] = $this->keepResponse();
            $undo[] = $this->keepStatics();
            $undo[] = $this->keepState();
            $undo[] = RowCountTransactions::hide($this->guard);
            $this->guard->watchConnections($app);
            $undo[] = RowCountConnections::keep($this->guard);
            $undo[] = $this->sandbox($app, $params);

            $undo[] = static function () use ($level): void {
                while (ob_get_level() > $level && ob_end_clean()) {
                }
            };
            ob_start();
            MadBlade::isolated($fn);
        } finally {
            RowCountNotRestored::unless(array_reverse($undo));
        }
    }

    private function keepGlobals(array $params): \Closure
    {
        $kept = [$_GET, $_POST, $_REQUEST, $_SERVER, $_COOKIE, $_FILES, $_SESSION ?? null, date_default_timezone_get()];

        $_GET     = $params;
        $_POST    = [];
        $_FILES   = [];
        $_REQUEST = $params + ['class' => class_basename($this->class)];
        $_SERVER  = array_merge($_SERVER, [
            'REQUEST_METHOD'        => 'GET',
            'HTTP_X_MAD_PARTIAL'    => '1',
            'HTTP_X_MAD_ROW_ATTACH' => '1',
            'HTTP_X_MAD_EMBED'      => $this->embed,
            'QUERY_STRING'          => http_build_query($params),
        ]);

        return static function () use ($kept): void {
            [$_GET, $_POST, $_REQUEST, $_SERVER, $_COOKIE, $_FILES, $session, $zone] = $kept;
            if ($session === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $session;
            }
            date_default_timezone_set($zone);
        };
    }

    /** A tela que muda a configuração do app (o banco, por exemplo) muda a consulta por fora: sem número. */
    private function keepConfig(Container $app): \Closure
    {
        $config     = $app->make('config');
        $kept       = $config->all();
        $translator = $app->bound('translator') ? $app->make('translator') : null;
        $locale     = $translator?->getLocale();

        return function () use ($config, $kept, $translator, $locale): void {
            if ($config->all() !== $kept) {
                \Closure::bind(function () use ($kept): void {
                    $this->items = $kept;
                }, $config, \Illuminate\Config\Repository::class)();
                $this->guard->refused ??= new RowCountRefused('a tela mudou a configuração do app');
            }
            if ($translator !== null && $translator->getLocale() !== $locale) {
                $translator->setLocale($locale);
            }
        };
    }

    private function keepResponse(): \Closure
    {
        $headers = headers_list();
        $status  = http_response_code();

        return static function () use ($headers, $status): void {
            if (headers_sent()) {
                return;
            }
            if (headers_list() !== $headers) {
                header_remove();
                foreach ($headers as $header) {
                    header($header, false);
                }
            }
            if (is_int($status) && http_response_code() !== $status) {
                http_response_code($status);
            }
        };
    }

    private function keepStatics(): \Closure
    {
        $kept = [];
        foreach (self::STATICS as $class => $fresh) {
            if (!class_exists($class)) {
                continue;
            }
            $ref = new \ReflectionClass($class);
            foreach ($ref->getProperties(\ReflectionProperty::IS_STATIC) as $prop) {
                if (!$prop->isInitialized() || $prop->getDeclaringClass()->getName() !== $class) {
                    continue;
                }
                $kept[] = [$prop, $prop->getValue()];
                if ($fresh && $prop->getName() !== 'secret') {
                    $prop->setValue(null, $prop->getDefaultValue());
                }
            }
        }
        // `static::$title` sem o `$title` da tela mudaria TODAS as telas: os
        // ajustes que moram nas classes do framework voltam também. As memórias
        // privadas dele (colunas, relações) valem para a página toda.
        for ($ref = new \ReflectionClass($this->class); $ref !== false; $ref = $ref->getParentClass()) {
            if (!RowCountSource::isPackage($ref->getName(), (string) $ref->getFileName())) {
                continue;
            }
            foreach ($ref->getProperties(\ReflectionProperty::IS_STATIC) as $prop) {
                if ($prop->getDeclaringClass()->getName() === $ref->getName() && $prop->isInitialized()
                    && !$prop->isPrivate() && property_exists(\Mad\Component\MadComponent::class, $prop->getName())) {
                    $kept[] = [$prop, $prop->getValue()];
                }
            }
        }

        return static function () use ($kept): void {
            foreach ($kept as [$prop, $value]) {
                $prop->setValue(null, $value);
            }
        };
    }

    /** Os Models e as estáticas do app voltam; se outra classe do app mudou, sem número. */
    private function keepState(): \Closure
    {
        $restore = $this->state->keep();

        return function () use ($restore): void {
            $class = $restore();
            if ($class !== null) {
                $this->guard->refused ??= new RowCountRefused('a tela mudou o estado do app (' . $class . ')');
            }
        };
    }

    /** O app da tela de dentro: cópia do container, com cópias do que ela pode mexer. */
    private function sandbox(Container $app, array $params): \Closure
    {
        // Montados no app de verdade: compilar uma view grava arquivo, e isso não é da tela.
        foreach (['view', 'blade.compiler'] as $service) {
            if ($app->bound($service)) {
                $app->make($service);
            }
        }
        $box = clone $app;
        $put = \Closure::bind(static function (Container $box, string $name, mixed $value): void {
            // Direto na lista, sem `instance()`: ele avisaria quem escuta a
            // troca do serviço, e o aviso alcança objetos do app de fora.
            unset($box->bindings[$name]);
            $box->instances[$name] = $value;
        }, null, Container::class);

        foreach ($this->state->copied(\Closure::bind(fn (): array => $this->instances, $app, Container::class)()) as $name => $copy) {
            $put($box, $name, $copy);
        }
        $put($box, 'app', $box);
        $put($box, Container::class, $box);

        $events = clone $app->make('events');
        \Closure::bind(fn () => $this->container = $box, $events, \Illuminate\Events\Dispatcher::class)();
        $events->setQueueResolver(fn () => $this->guard->refuse('fila', true));
        $put($box, 'events', $events);
        Model::setEventDispatcher($events);

        $store = $this->boxSession($app, $box, $put);

        $request = Request::create('/', 'GET', $params, $app->bound('request') ? $app->make('request')->cookies->all() : []);
        if ($app->bound('request')) {
            $outer = $app->make('request');
            $request->headers->replace($outer->headers->all());
            $request->server->replace($_SERVER);
            $request->setRouteResolver(static fn () => null);
        }
        $request->headers->set('X-Mad-Partial', '1');
        $request->headers->set('X-Mad-Row-Attach', '1');
        $request->headers->set('X-Mad-Embed', $this->embed);
        if ($store !== null) {
            $request->setLaravelSession($store);
        }
        $put($box, 'request', $request);

        if ($app->bound('cookie')) {
            $put($box, 'cookie', clone $app->make('cookie'));
        }
        if ($app->bound('auth')) {
            $this->boxAuth($app, $box, $put, $store, $request);
        }
        if ($app->bound('url') && $app->resolved('url')) {
            $url = clone $app->make('url');
            $url->setRequest($request);
            $put($box, 'url', $url);
        }
        if ($app->bound('view') && $app->resolved('view')) {
            $view = clone $app->make('view');
            $view->flushState();
            $view->share('__env', $view);
            $view->share('app', $box);
            $put($box, 'view', $view);
        }
        if ($app->bound('cache')) {
            // Um só para a página: o que a 1ª linha buscou no cache serve às outras.
            $this->cache ??= new RowCountCache($box, $app->make('cache'));
            $put($box, 'cache', $this->cache);
            $put($box, 'cache.store', $this->cache->driver());
        }
        foreach (self::scopedNames() as $name) {
            if (!isset($this->scoped[$name]) && $app->bound($name)) {
                $this->scoped[$name] = clone $app->make($name);
            }
            if (isset($this->scoped[$name])) {
                $put($box, $name, $this->scoped[$name]);
            }
        }
        foreach (['redirect', \Illuminate\Cache\RateLimiter::class, \Illuminate\Contracts\Routing\ResponseFactory::class] as $service) {
            $box->forgetInstance($service);
        }
        $put($box, 'files', new RowCountFiles($this->guard));
        $this->guard->blockServices($box);

        Container::setInstance($box);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($box);

        return function () use ($app, $box): void {
            try {
                foreach (self::scopedNames() as $name) {
                    if (!isset($this->scoped[$name]) && $box->bound($name)) {
                        $this->scoped[$name] = $box->make($name);
                    }
                }
            } catch (\Throwable) {
                // Só memória: a próxima linha lê de novo.
            } finally {
                // As instâncias resolvidas das fachadas voltam com as estáticas (STATICS).
                Container::setInstance($app);
                Facade::setFacadeApplication($app);
            }
        };
    }

    /** @return list<string> */
    private static function scopedNames(): array
    {
        static $names = null;

        return $names ??= array_map(
            static fn (string $class, string $const): string => (string) (new \ReflectionClassConstant($class, $const))->getValue(),
            array_keys(self::SCOPED),
            self::SCOPED,
        );
    }

    private function boxSession(Container $app, Container $box, \Closure $put): ?\Illuminate\Session\Store
    {
        if (!$app->bound('session') || !$app->bound('session.store')) {
            return null;
        }
        $real = $app->make('session.store');
        if (!$real instanceof \Illuminate\Session\Store) {
            return null;
        }
        $store = clone $real;
        // `session()->save()` na tela não chega ao armazenamento de verdade.
        $store->setHandler(new \Illuminate\Session\NullSessionHandler());
        $manager = clone $app->make('session');
        \Closure::bind(function () use ($box, $store): void {
            $this->container = $box;
            $this->drivers   = [$this->getDefaultDriver() => $store];
        }, $manager, \Illuminate\Support\Manager::class)();
        $put($box, 'session', $manager);
        $put($box, 'session.store', $store);

        return $store;
    }

    private function boxAuth(Container $app, Container $box, \Closure $put, ?\Illuminate\Session\Store $store, Request $request): void
    {
        $auth = clone $app->make('auth');
        \Closure::bind(function () use ($box, $store, $request): void {
            $this->app = $box;
            foreach ($this->guards as $name => $guard) {
                $guard = clone $guard;
                \Closure::bind(function () use ($box, $store, $request): void {
                    if (isset($this->user) && is_object($this->user)) {
                        $this->user = clone $this->user;
                    }
                    if ($store !== null && property_exists($this, 'session')) {
                        $this->session = $store;
                    }
                    if (property_exists($this, 'request')) {
                        $this->request = $request;
                    }
                    if (property_exists($this, 'cookie') && $box->bound('cookie')) {
                        $this->cookie = $box->make('cookie');
                    }
                    if (property_exists($this, 'events')) {
                        $this->events = $box->make('events');
                    }
                }, $guard, $guard)();
                $this->guards[$name] = $guard;
            }
        }, $auth, \Illuminate\Auth\AuthManager::class)();
        $auth->resolveUsersUsing(static fn ($guard = null) => $auth->guard($guard)->user());
        $request->setUserResolver($auth->userResolver());
        $put($box, 'auth', $auth);
        $box->forgetInstance('auth.driver');
    }
}
