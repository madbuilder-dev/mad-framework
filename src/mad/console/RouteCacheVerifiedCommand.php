<?php

namespace Mad\Console;

use Illuminate\Container\Container;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\AbstractRouteCollection;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Facade;
use Mad\Routing\MadRoutes;
use RuntimeException;
use Throwable;

/**
 * `php artisan mad:route:cache` — cache de rotas que só fica no lugar se for
 * idêntico às rotas sem cache. Feito para quem publica:
 *
 *   php artisan mad:route:cache           gera, confere e ativa (sai 0)
 *   php artisan mad:route:cache --clear   apaga
 *
 * O arquivo é montado ao lado, conferido num app novo que sobe por ele, e só
 * então toma o lugar do atual. A conferência:
 *  1. a lista, na ordem: método, endereço, middleware, ação, parâmetros e nome;
 *  2. os mapas do MadRoutes (endereço de cada tela, herança de permissão, site);
 *  3. o casamento: cada rota é pedida nas duas listas e tem de cair na mesma.
 *     O cache casa por outro algoritmo, e duas rotas no mesmo endereço poderiam
 *     trocar de vez com a lista igual.
 *
 * Qualquer diferença ou erro: apaga o cache (o anterior também), mostra o
 * motivo e sai com 1. Sem cache o app funciona, só monta as rotas a cada pedido.
 */
class RouteCacheVerifiedCommand extends MadRouteCacheCommand
{
    protected $signature = 'mad:route:cache
        {--clear : Só apaga o cache de rotas}';

    protected $description = 'Gera o cache de rotas, confere com as rotas sem cache e só o ativa se forem idênticas';

    /** Diferenças mostradas no console; o resto vira contagem. */
    private const SHOWN = 10;

    public function handle()
    {
        $path = $this->laravel->getCachedRoutesPath();

        if ($this->option('clear')) {
            $this->files->delete($path);
            $this->components->info('Cache de rotas apagado.');

            return self::SUCCESS;
        }

        $tmp = $path . '.' . getmypid() . '.tmp';

        try {
            $count = $this->buildVerified($tmp);
            if (! @rename($tmp, $path)) {
                throw new RuntimeException('sem permissão para gravar ' . $path);
            }
        } catch (Throwable $e) {
            $this->files->delete($path);
            $this->components->error('Cache de rotas NÃO ativado: ' . $e->getMessage());
            $this->components->warn('O app segue sem cache de rotas (funciona igual, só monta as rotas a cada pedido).');

            return self::FAILURE;
        } finally {
            $this->files->delete($tmp);
            $this->backToThisApplication();
        }

        $this->components->info("Cache de rotas ativo: {$count} rotas, idênticas às de sem cache.");

        return self::SUCCESS;
    }

    /** Grava o cache em `$tmp` e confere; devolve quantas rotas ele tem. */
    private function buildVerified(string $tmp): int
    {
        // 1. Sem cache: `$tmp` ainda não existe, então o app monta as rotas.
        $plain = $this->bootWith($tmp);
        $routes = $plain['router']->getRoutes();
        $routes->refreshNameLookups();
        $routes->refreshActionLookups();
        if (count($routes) === 0) {
            throw new RuntimeException('o app não tem rotas.');
        }

        $expected = $this->describeAll($routes);
        $state = MadRoutes::exportState();
        // Antes do prepareForSerialization(), que mexe nas rotas.
        $expectedMatches = $this->matches($plain, $this->probes($routes));

        foreach ($routes as $route) {
            $route->prepareForSerialization();
        }
        $this->files->put($tmp, $this->buildRouteCacheFile($routes));

        // 2. Pelo cache.
        $cached = $this->bootWith($tmp);
        $loaded = $cached['router']->getRoutes();
        if (! $loaded instanceof CompiledRouteCollection) {
            throw new RuntimeException('o arquivo gerado foi descartado ao subir (algum arquivo de rota com data no futuro?).');
        }

        $this->assertSameList($expected, $this->describeAll($loaded));
        if ($state !== MadRoutes::exportState()) {
            throw new RuntimeException('o mapa de endereços das telas ficou diferente.');
        }
        $this->assertSameMatches($expectedMatches, $this->matches($cached, array_keys($expectedMatches)));

        return count($expected);
    }

    /** App novo, com o cache de rotas em `$path` (que pode não existir). */
    private function bootWith(string $path): Application
    {
        $had = array_key_exists('APP_ROUTES_CACHE', $_SERVER);
        $previous = $_SERVER['APP_ROUTES_CACHE'] ?? null;
        $_SERVER['APP_ROUTES_CACHE'] = $path;

        try {
            Facade::clearResolvedInstances();
            $app = require $this->laravel->bootstrapPath('app.php');
            $app->make(ConsoleKernel::class)->bootstrap();

            return $app;
        } finally {
            if ($had) {
                $_SERVER['APP_ROUTES_CACHE'] = $previous;
            } else {
                unset($_SERVER['APP_ROUTES_CACHE']);
            }
        }
    }

    /** O comando pode ter sido chamado de dentro do app (`Artisan::call`): os globais voltam a ele. */
    private function backToThisApplication(): void
    {
        Container::setInstance($this->laravel);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->laravel);
        if ($this->laravel->bound('db')) {
            Model::setConnectionResolver($this->laravel['db']);
        }
        if ($this->laravel->bound('events')) {
            Model::setEventDispatcher($this->laravel['events']);
        }
    }

    /** @return list<string> uma linha por rota, na ordem */
    private function describeAll(AbstractRouteCollection $routes): array
    {
        return array_values(array_map($this->describe(...), $routes->getRoutes()));
    }

    private function describe(Route $route): string
    {
        $action = $route->getAction();
        $name = (string) ($action['as'] ?? '');
        // A função anônima volta do cache como outro objeto (vale a posição), e o
        // prefixo volta sem a barra inicial (já está dentro do endereço).
        unset($action['uses'], $action['prefix'], $action['as'], $action['controller'], $action['middleware'], $action['excluded_middleware']);

        return implode('|', $route->methods()) . ' ' . $route->getDomain() . '/' . ltrim($route->uri(), '/')
            . ' → ' . $route->getActionName()
            . ' ' . $this->json([
                'middleware' => array_values($route->middleware()),
                'sem' => array_values($route->excludedMiddleware()),
                'nome' => str_starts_with($name, 'generated::') ? '' : $name,
                'onde' => $route->wheres,
                'valores' => $route->defaults,
                'reserva' => $route->isFallback,
                'trava' => [$route->locksFor(), $route->waitsFor()],
                'campos' => $route->bindingFields(),
                'excluidos' => $route->allowsTrashedBindings(),
                'acao' => array_filter($action, static fn ($v): bool => $v !== null && $v !== [] && $v !== ''),
            ]);
    }

    private function json(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    /**
     * Um pedido por rota e método, mais um sem o parâmetro opcional.
     *
     * @return list<string> "MÉTODO host/caminho"
     */
    private function probes(AbstractRouteCollection $routes): array
    {
        $out = [];
        foreach ($routes->getRoutes() as $route) {
            $host = $route->getDomain() ?? 'localhost';
            foreach ([true, false] as $withOptional) {
                $uri = $this->fill($host . '/' . ltrim($route->uri(), '/'), $route->wheres, $withOptional);
                if ($uri === null) {
                    continue;
                }
                foreach ($route->methods() as $method) {
                    $out[$method . ' ' . $uri] = true;
                }
            }
        }

        return array_keys($out);
    }

    /**
     * Troca os parâmetros por um valor que a restrição aceita; null = nenhum serviu.
     *
     * @param array<string, string> $wheres
     */
    private function fill(string $uri, array $wheres, bool $withOptional): ?string
    {
        $failed = false;
        $uri = (string) preg_replace_callback('/\{(\w+)(?::\w+)?(\?)?\}/', static function (array $m) use ($wheres, $withOptional, &$failed): string {
            if (($m[2] ?? '') === '?' && ! $withOptional) {
                return '';
            }
            foreach (['1', 'abc', 'a-b', 'google', str_repeat('a1', 32), '_public/a.png', 'a.webp', 'a.pdf'] as $value) {
                if (! isset($wheres[$m[1]]) || @preg_match('#^(?:' . str_replace('#', '\#', $wheres[$m[1]]) . ')$#u', $value) === 1) {
                    return $value;
                }
            }
            $failed = true;

            return '';
        }, $uri);

        return $failed ? null : rtrim($uri, '/');
    }

    /**
     * @param list<string> $probes
     * @return array<string, string> pedido => rota que o atende
     */
    private function matches(Application $app, array $probes): array
    {
        $routes = $app['router']->getRoutes();
        $out = [];
        foreach ($probes as $probe) {
            [$method, $url] = explode(' ', $probe, 2);
            try {
                $out[$probe] = $this->describe($routes->match(Request::create('http://' . $url, $method)));
            } catch (Throwable $e) {
                $out[$probe] = $e::class;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $expected
     * @param list<string> $actual
     */
    private function assertSameList(array $expected, array $actual): void
    {
        if ($expected === $actual) {
            return;
        }
        $missing = array_diff($expected, $actual);
        $extra = array_diff($actual, $expected);
        $this->show('sumiu no cache', $missing);
        $this->show('só no cache', $extra);

        throw new RuntimeException($missing === [] && $extra === []
            ? 'as rotas ficaram em outra ordem.'
            : sprintf('a lista ficou diferente (%d rotas sem cache, %d com cache).', count($expected), count($actual)));
    }

    /**
     * @param array<string, string> $expected
     * @param array<string, string> $actual
     */
    private function assertSameMatches(array $expected, array $actual): void
    {
        $wrong = [];
        foreach ($expected as $probe => $route) {
            if (($actual[$probe] ?? null) !== $route) {
                $wrong[] = "{$probe}\n      sem cache: {$route}\n      com cache: " . ($actual[$probe] ?? '-');
            }
        }
        if ($wrong === []) {
            return;
        }
        $this->show('atendido por outra rota', $wrong);

        throw new RuntimeException(count($wrong) . ' endereço(s) caem em outra rota com o cache.');
    }

    /** @param array<array-key, string> $lines */
    private function show(string $label, array $lines): void
    {
        foreach (array_slice($lines, 0, self::SHOWN) as $line) {
            $this->line("  <comment>{$label}:</comment> {$line}");
        }
        if (count($lines) > self::SHOWN) {
            $this->line('  … e mais ' . (count($lines) - self::SHOWN));
        }
    }
}
