<?php

namespace Mad\Support;

use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Mad\Database\TenantContext;
use Mad\Database\UnitContext;
use Mad\Http\Middleware\StartRun;

/**
 * Valores que o framework guarda em memória enquanto atende um pedido, um
 * trabalho da fila ou uma tarefa agendada. Cada um começa com os da subida do
 * app: o que o app fixou no provider continua valendo em todos.
 *
 *  - {@see RUN} e {@see SETTINGS}: voltam ao valor declarado na classe;
 *  - {@see KEPT}, unidade ({@see UnitContext}) e empresa ({@see TenantContext}):
 *    voltam ao valor que tinham antes.
 *
 * Trabalho síncrono roda no meio de uma tela: começa com a unidade e a empresa
 * dela e as devolve no fim; o resto fica como está. Onde cada pedido tem o
 * próprio processo (PHP-FPM, CGI, mod_php) não há o que fazer na web.
 */
final class RunState
{
    /** Marca, no container, de que há um pedido em andamento. */
    private const OPEN = 'mad.run_state.open';

    /** Um pedido por processo (ou memória de classe zerada a cada pedido). */
    private const ONE_REQUEST = ['fpm-fcgi', 'cgi-fcgi', 'cgi', 'apache2handler', 'litespeed', 'cli-server'];

    /** @var array<string, list<string>> */
    private const RUN = [
        \Mad\Ui\MadAction::class               => ['forwardParams'],
        \Mad\Ui\MadUserError::class            => ['issued'],
        \Mad\Ui\Menu\MadMenu::class            => ['fallbackState'],
        \Mad\Grid\MadGridSelection::class      => ['current'],
        \Mad\Http\MadRequest::class            => ['captured'],
        \Mad\Http\CurrentControl::class        => ['class'],
        \Mad\Http\RequestId::class             => ['id'],
        \Mad\Http\TransactionId::class         => ['stack'],
        \Mad\Http\ShellContent::class          => ['running'],
        \Mad\Mcp\McpCurrentUser::class         => ['userId', 'login', 'groupIds'],
        \Mad\Component\MadRenderContext::class => ['stack', 'components', 'pivotNotices'],
        \Mad\Registry\MadVarRegistry::class    => ['vars'],
        \Mad\Form\MadForm::class               => ['detailLoadFailed'],
        \Mad\Form\MadFormRegistry::class       => [
            'fields', 'detailForms', 'fieldLists', 'detailFileColumns', 'captures', 'labelSources', 'guards',
            'editorDepth', 'editorOnly', 'pendingFormulas', 'acting', 'requestSchema', 'requestSchemaToken',
            'pendingRelCombos', 'pendingExprCombos', 'comboSources',
        ],
        \Mad\Ai\CodingPlanAgentRunner::class   => ['session'],
        \Mad\Ai\AiCallCost::class              => ['cost'],
        \Mad\Ai\AiTurnUsage::class             => ['turns'],
        'Mad\\Util\\MadSqlCollector'           => ['queries', 'lastStart', 'bridgedPending'],
        'Mad\\Util\\MadDumpModal'              => ['pending'],
        'BRuntimeCache'                        => ['cache'],
        'App\\Service\\Email\\MailService'     => ['lastDropped'],
    ];

    /**
     * Configuração lida uma vez por pedido. Só na web: a fila segue lendo uma
     * vez por processo.
     *
     * @var array<string, list<string>>
     */
    private const SETTINGS = [
        \Mad\Ai\MadAi::class                         => ['booted', 'modo', 'motivoNenhum', 'openrouterChoice', 'session'],
        \Mad\Service\MadUploadStorage::class         => ['diskName', 'resolved'],
        \Mad\Support\AppCurrency::class              => ['memo'],
        \Mad\Ui\MadToastPosition::class              => ['memo'],
        'App\\Service\\Sys\\PreferenceService'       => ['initialized', 'preferences'],
        'App\\Service\\Iam\\AppConfigService'        => ['memo'],
        'App\\Service\\Iam\\SecuritySettings'        => ['memo'],
        'App\\Service\\Iam\\PasswordPolicyService'   => ['memo'],
        'App\\Service\\Iam\\UnitLicenseService'      => ['licenseMemo', 'statusMemo', 'contractedMemo'],
        'App\\Service\\Billing\\BillingSettings'     => ['memo'],
        'App\\Control\\Iam\\UnitList'                 => ['licenseRowMemo'],
        'App\\Control\\Iam\\TenantList'               => ['licenseRowMemo'],
    ];

    /** @var array<string, list<string>> */
    private const KEPT = [
        'MadTrace'                       => ['context'],
        \Mad\I18n\MadLang::class         => ['locale'],
        \Mad\Site\MadSiteAssets::class   => ['siteEnabled', 'docsEnabled', 'madUiEnabled', 'headExtras', 'bodyExtras'],
    ];

    /** @var array<string, mixed>|null o que havia no fim da subida (web) */
    private static ?array $boot = null;

    /** Um pedido começou e ainda não teve o fim? */
    private static bool $running = false;

    /** @var \WeakMap<object, array<string, mixed>>|null o que havia antes de cada trabalho ou tarefa */
    private static ?\WeakMap $before = null;

    /** @var \WeakMap<Application, true>|null apps que já têm o fim do pedido na fila de encerramento */
    private static ?\WeakMap $closing = null;

    /** @var array<string, array{0: \ReflectionProperty, 1: mixed}|null> */
    private static array $slots = [];

    // ── fila e agendador ────────────────────────────────────────────────────

    /**
     * Liga os ouvintes. No register() do pacote, para guardar o valor de antes
     * mesmo quando o app tem um ouvinte próprio que fixa a unidade.
     */
    public static function listen(Dispatcher $events): void
    {
        $events->listen(JobProcessing::class, static fn (JobProcessing $e) => self::enter($e->job, ! $e->job instanceof SyncJob));
        // JobAttempted é o fim de toda tentativa, depois do failed(). O JobFailed
        // também sai no meio do trabalho que chama `$this->fail()` e segue rodando.
        $events->listen(JobAttempted::class, static fn (JobAttempted $e) => self::leave($e->job));

        $events->listen(ScheduledTaskStarting::class, static fn (ScheduledTaskStarting $e) => self::enter($e->task, true));
        foreach ([ScheduledTaskFinished::class, ScheduledTaskFailed::class] as $end) {
            $events->listen($end, static fn (object $e) => self::leave($e->task));
        }

        // Octane, pelo nome: o pacote não depende dele. O pedido começa antes dos
        // ouvintes do app, que podem fixar a unidade dele; o que deu erro fora do
        // Kernel não passa pelo encerramento.
        $events->listen('Laravel\\Octane\\Events\\RequestReceived', static fn (object $e) => self::open($e->sandbox));
        $events->listen('Laravel\\Octane\\Events\\WorkerErrorOccurred', static fn (object $e) => self::finish($e->sandbox));
    }

    private static function enter(object $run, bool $own): void
    {
        self::$before ??= new \WeakMap();
        $state = self::context();
        // Só no processo da fila ou do agendador: dentro de um pedido, a tela e
        // a sessão são de quem está nela.
        if ($own && app()->runningInConsole()) {
            $state['values']  = self::read(self::RUN) + self::read(self::KEPT);
            $state['session'] = self::sessionValues();
            self::clear(self::RUN);
        }
        self::$before[$run] = $state;
    }

    private static function leave(object $run): void
    {
        $state = self::$before[$run] ?? null;
        if ($state === null) {
            return;
        }
        unset(self::$before[$run]);
        self::putContext($state);
        if (isset($state['values'])) {
            self::clear(self::RUN);
            self::clear(self::KEPT);
            self::write($state['values']);
            self::putSession($state['session']);
        }
    }

    // ── web ─────────────────────────────────────────────────────────────────

    /** Liga o começo e o fim de cada pedido, onde o processo atende um depois do outro. */
    public static function serve(Application $app): void
    {
        if (in_array(PHP_SAPI, self::ONE_REQUEST, true) || $app->runningInConsole() || ! $app->bound(Kernel::class)) {
            return;
        }
        $kernel = $app->make(Kernel::class);
        if (method_exists($kernel, 'prependMiddleware')) {
            $kernel->prependMiddleware(StartRun::class);
            $app->terminating(static fn () => self::close(app()));
        }
        // O worker do Octane começou: os valores da subida são estes, antes de
        // qualquer pedido. No booted(), para vir depois dos ouvintes do app.
        $app->booted(static fn ($app) => $app['events']->listen('Laravel\\Octane\\Events\\WorkerStarting', static fn () => self::remember()));
    }

    private static function remember(): void
    {
        self::$boot ??= self::context() + ['values' => self::read(self::KEPT)];
    }

    /**
     * Começo de um pedido. O pedido feito por dentro de outro não conta: a tela
     * de fora ainda está sendo montada.
     */
    public static function open(Application $app): void
    {
        if ($app->bound(self::OPEN)) {
            return;
        }
        $app->instance(self::OPEN, true);
        self::remember();
        // Só quando o anterior não chegou ao fim: o app pode já ter fixado a
        // unidade deste.
        if (self::$running) {
            self::reset();
        }
        self::$running = true;
    }

    /**
     * Fim de um pedido, depois do que ele mesmo deixou para depois da resposta:
     * a limpeza entra no fim da fila de encerramento do app.
     */
    private static function close(Application $app): void
    {
        self::$closing ??= new \WeakMap();
        if ($app->bound(self::OPEN) && ! isset(self::$closing[$app])) {
            self::$closing[$app] = true;
            $app->terminating(static fn () => self::finish(app()));
        }
    }

    private static function finish(Application $app): void
    {
        if ($app->bound(self::OPEN)) {
            $app->forgetInstance(self::OPEN);
            self::reset();
            self::$running = false;
        }
    }

    /** Tudo como no fim da subida do app. */
    private static function reset(): void
    {
        self::clear(self::RUN);
        self::clear(self::SETTINGS);
        self::clear(self::KEPT);
        self::write(self::$boot['values']);
        self::putContext(self::$boot);
    }

    // ── unidade e empresa ───────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private static function context(): array
    {
        return [
            'tenant' => TenantContext::overridden() ? [TenantContext::id(), TenantContext::fromToken()] : null,
            'unit'   => UnitContext::overridden() ? [UnitContext::id(), UnitContext::fromToken()] : null,
        ];
    }

    /** @param array<string, mixed> $state */
    private static function putContext(array $state): void
    {
        foreach (['tenant' => TenantContext::class, 'unit' => UnitContext::class] as $key => $class) {
            if ($state[$key] === null) {
                $class::clear();
            } elseif ($state[$key][1]) {
                $class::setFromToken($state[$key][0]);
            } else {
                $class::set($state[$key][0]);
            }
        }
    }

    // ── sessão em memória da fila ───────────────────────────────────────────

    /** @return array<string, mixed> */
    private static function sessionValues(): array
    {
        try {
            return app()->resolved('session') ? session()->all() : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /** @param array<string, mixed> $values */
    private static function putSession(array $values): void
    {
        try {
            if (app()->resolved('session') && session()->all() !== $values) {
                session()->flush();
                session()->put($values);
            }
        } catch (\Throwable) {
            // sem sessão utilizável: nada a devolver
        }
    }

    // ── valores das classes ─────────────────────────────────────────────────

    /**
     * @param  array<string, list<string>>  $map
     * @return array<string, array<string, mixed>>
     */
    private static function read(array $map): array
    {
        $values = [];
        foreach ($map as $class => $names) {
            foreach ($names as $name) {
                if (($slot = self::slot($class, $name)) !== null) {
                    $values[$class][$name] = $slot[0]->getValue();
                }
            }
        }

        return $values;
    }

    /** @param array<string, array<string, mixed>> $values */
    private static function write(array $values): void
    {
        foreach ($values as $class => $named) {
            foreach ($named as $name => $value) {
                self::slot($class, $name)[0]->setValue(null, $value);
            }
        }
    }

    /** @param array<string, list<string>> $map */
    private static function clear(array $map): void
    {
        foreach ($map as $class => $names) {
            foreach ($names as $name) {
                if (($slot = self::slot($class, $name)) !== null) {
                    $slot[0]->setValue(null, $slot[1]);
                }
            }
        }
    }

    /**
     * A propriedade e o valor declarado dela. Null enquanto a classe não foi
     * carregada (não há o que voltar) ou quando o app tem uma versão da classe
     * sem a propriedade.
     *
     * @return array{0: \ReflectionProperty, 1: mixed}|null
     */
    private static function slot(string $class, string $name): ?array
    {
        $key = $class . '::' . $name;
        if (array_key_exists($key, self::$slots)) {
            return self::$slots[$key];
        }
        if (! class_exists($class, false)) {
            return null;
        }
        $property = property_exists($class, $name) ? new \ReflectionProperty($class, $name) : null;

        return self::$slots[$key] = $property?->isStatic() && $property->hasDefaultValue()
            ? [$property, $property->getDefaultValue()]
            : null;
    }

    /** @internal testes: o processo volta a ser como novo. */
    public static function _resetForTests(): void
    {
        self::$boot    = null;
        self::$running = false;
        self::$before  = null;
        self::$closing = null;
    }
}
