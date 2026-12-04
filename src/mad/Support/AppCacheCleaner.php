<?php

declare(strict_types=1);

namespace Mad\Support;

use Dotenv\Dotenv;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Artisan;

/**
 * Limpa os caches do Laravel fora de um deploy (Central de Comando › Operações ›
 * Limpar caches, fórum #479): configuração, rotas, eventos e telas.
 *
 * Lista fixa, sem parâmetro. Nunca `optimize:clear` nem `cache:clear`: eles
 * esvaziam também o cache da APLICAÇÃO (travas, limite de tentativas, revisão de
 * permissão). Só limpa, não refaz: refazer com um `.env` errado congelaria o erro
 * e deixaria o app fora do ar, sem esta tela para desfazer.
 *
 * Cada passo roda sozinho: se um falha, os outros seguem. Os comandos do Laravel
 * dizem "cleared" mesmo sem conseguir apagar, então quem decide é o arquivo.
 */
final class AppCacheCleaner
{
    public const OK      = 'ok';
    public const EMPTY   = 'empty';   // não havia cache
    public const SKIPPED = 'skipped'; // limpar derrubaria o app
    public const FAILED  = 'failed';

    /** Passo => comando, nesta ordem. */
    public const STEPS = [
        'config'  => 'config:clear',
        'routes'  => 'route:clear',
        'events'  => 'event:clear',
        'views'   => 'view:clear',
        'workers' => 'queue:restart',
    ];

    /** Espera pelos pedidos que já escolheram o cache de rotas ou de eventos (ver MadRouteCacheGuard::retire). */
    private const GRACE_MS = 1000;

    public function __construct(private readonly Application $app)
    {
    }

    /**
     * @return array<string, array{status: string, reason: string, count: int}> por passo.
     *         `reason`: permission | error | env_missing | env_invalid | env_no_key
     *         `count`: telas apagadas, ou arquivos que sobraram quando falha
     */
    public function run(): array
    {
        $out = [];
        $retired = $this->retire();
        foreach (array_keys(self::STEPS) as $step) {
            try {
                $out[$step] = match ($step) {
                    'config'  => $this->config(),
                    'routes'  => $this->file($step, $this->app->getCachedRoutesPath()),
                    'events'  => $this->file($step, $this->app->getCachedEventsPath()),
                    'views'   => $this->views(),
                    'workers' => $this->workers(),
                };
            } catch (\Throwable $e) {
                report($e);
                $out[$step] = self::result(self::FAILED, 'error');
            }
        }
        foreach ($retired as $path => $mtime) {
            if (is_file($path)) {
                @touch($path, $mtime); // não saiu: volta a valer como antes
            }
        }

        return $out;
    }

    /** @return array<string, int> caminho => data que o arquivo tinha */
    private function retire(): array
    {
        $out = [];
        foreach ([$this->app->getCachedRoutesPath(), $this->app->getCachedEventsPath()] as $path) {
            clearstatcache(true, $path);
            $mtime = is_file($path) ? (int) filemtime($path) : 0;
            if (MadRouteCacheGuard::retire($path)) {
                $out[$path] = $mtime;
            }
        }
        if ($out !== []) {
            usleep(self::GRACE_MS * 1000);
        }

        return $out;
    }

    /** O app fica na memória entre um pedido e outro? Então só relê a configuração quando reiniciado. */
    public static function persistent(): bool
    {
        return ! empty($_SERVER['LARAVEL_OCTANE']);
    }

    private function config(): array
    {
        $path = $this->app->getCachedConfigPath();
        // Com a configuração em cache o app nem abre o .env: um arquivo quebrado
        // ali só derruba o app na hora em que o cache sai.
        if (is_file($path) && ($problem = $this->envProblem()) !== null) {
            return self::result(self::SKIPPED, $problem);
        }

        return $this->file('config', $path);
    }

    private function file(string $step, string $path): array
    {
        clearstatcache(true, $path);
        $had = is_file($path);
        Artisan::call(self::STEPS[$step]);
        clearstatcache(true, $path);

        return match (true) {
            is_file($path) => self::result(self::FAILED, 'permission', 1),
            $had           => self::result(self::OK),
            default        => self::result(self::EMPTY),
        };
    }

    private function views(): array
    {
        $before = $this->compiledViews();
        Artisan::call(self::STEPS['views']);
        clearstatcache();

        // Com o app em uso as telas abertas já estão sendo compiladas de novo no
        // mesmo lugar: sobrou só o que continua sendo o MESMO arquivo.
        $left = 0;
        foreach ($before as $path => $id) {
            $left += (int) (self::fileId($path) === $id);
        }

        return match (true) {
            $left > 0      => self::result(self::FAILED, 'permission', $left),
            $before !== [] => self::result(self::OK, '', count($before)),
            default        => self::result(self::EMPTY),
        };
    }

    /** @return array<string, string> caminho => identidade do arquivo */
    private function compiledViews(): array
    {
        $files = glob(rtrim((string) config('view.compiled'), '/') . '/*.php') ?: [];
        $mad = storage_path('framework/mad-blade');
        if (is_dir($mad)) {
            try {
                $it = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($mad, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::LEAVES_ONLY,
                    \RecursiveIteratorIterator::CATCH_GET_CHILD,
                );
                foreach ($it as $file) {
                    if (str_ends_with($file->getFilename(), '.php')) {
                        $files[] = $file->getPathname();
                    }
                }
            } catch (\UnexpectedValueException) {
                // a pasta saiu no meio (outra limpeza): vale o que já foi lido
            }
        }

        clearstatcache();
        $out = [];
        foreach ($files as $path) {
            if (($id = self::fileId($path)) !== null) {
                $out[$path] = $id;
            }
        }

        return $out;
    }

    private static function fileId(string $path): ?string
    {
        $s = @stat($path);

        return $s === false ? null : $s['ino'] . ':' . $s['ctime'];
    }

    /**
     * O sinal que o Laravel já tem: cada worker termina o trabalho atual e sai, e
     * o supervisor o sobe com a configuração nova. Grava uma chave no cache da
     * aplicação, não apaga nada.
     */
    private function workers(): array
    {
        Artisan::call(self::STEPS['workers']);

        return self::result(self::OK);
    }

    /** Por que o app não subiria com o `.env` de agora (null = sobe). Nunca devolve conteúdo do arquivo. */
    private function envProblem(): ?string
    {
        $file = $this->app->environmentFilePath();
        $env = MadEnv::process('APP_ENV');
        if ($env !== null && is_file($file . '.' . $env)) {
            $file .= '.' . $env; // a mesma escolha do Laravel quando APP_ENV vem do servidor
        }

        $key = MadEnv::process('APP_KEY'); // variável do servidor (contêiner), sem .env
        if (! is_file($file) || ! is_readable($file)) {
            return $key !== null ? null : 'env_missing';
        }
        try {
            $vars = Dotenv::parse((string) file_get_contents($file));
        } catch (\Throwable) {
            return 'env_invalid'; // a mensagem do Dotenv traz o trecho do arquivo
        }

        return $key !== null || trim((string) ($vars['APP_KEY'] ?? '')) !== '' ? null : 'env_no_key';
    }

    /** @return array{status: string, reason: string, count: int} */
    private static function result(string $status, string $reason = '', int $count = 0): array
    {
        return ['status' => $status, 'reason' => $reason, 'count' => $count];
    }
}
