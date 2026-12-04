<?php

namespace Mad\Support;

use Illuminate\Contracts\Foundation\Application;

/**
 * Cache de rotas do Laravel (`bootstrap/cache/routes-v7.php`) que ficou para trás.
 *
 * `php artisan route:cache` (ou `optimize`, que hospedagens e instaladores
 * rodam) congela as rotas daquele momento. Depois disso, quem atualiza as telas
 * do app — `routes/web.php`, os apelidos de endereço (o `routes.php` de cada idioma em `lang/`) ou o
 * próprio framework — não muda nada para o navegador: a rota nova não existe e
 * o menu aponta para um "404 Not Found" sem erro em lugar nenhum (fórum #270, o
 * "Perfil" do menu do usuário numa hospedagem cPanel).
 *
 * O cache é só uma otimização. Ele é apagado (o mesmo que `route:clear`), e o
 * Laravel monta as rotas do jeito normal, quando:
 *  - algum arquivo que ele resume é mais novo que ele;
 *  - ele não traz a marca do framework na última linha ({@see marker()}): foi
 *    gerado por uma versão que guardava a lista incompleta;
 *  - a marca é de outra versão do framework ou de outro `config('mad')`. Há
 *    rotas que existem conforme a configuração (IA, chat, login da API, Driver
 *    REST); num contêiner a variável muda sem nenhum arquivo mudar, e uma rota
 *    desligada não pode continuar no ar pelo cache.
 *
 * Quem quiser o cache de volta roda `php artisan mad:route:cache`.
 *
 * FAIL-SAFE: nunca lança. Sem permissão para apagar, o cache é ignorado e o
 * aviso vai para o log.
 */
final class MadRouteCacheGuard
{
    private const MARK = '// mad-route-cache:';

    /** A impressão da configuração, no contêiner: calculada na mesma fase por quem gera e por quem confere. */
    private const FINGERPRINT = 'mad.route_cache.fingerprint';

    /** Data de um cache aposentado por {@see retire()}. */
    private const RETIRED = 1;

    /** Aposentado há mais que isto (limpeza que não terminou): apaga. */
    private const RETIRED_TTL = 10;

    /**
     * Aposenta o cache de rotas ou de eventos antes de apagar (fórum #479): os
     * pedidos novos já o ignoram, e os que começaram com ele ainda o acham — o
     * Laravel decide cedo no pedido e só lê o arquivo no fim do boot, então
     * apagar direto dava erro para quem estava no meio. Quem chama espera um
     * instante e roda o `*:clear`.
     *
     * @return bool false = não há cache, ou o arquivo é de outro usuário
     */
    public static function retire(string $cache): bool
    {
        return is_file($cache) && @touch($cache, self::RETIRED);
    }

    /** Cache aposentado há pouco: este pedido segue sem ele. */
    private static function skipRetired(Application $app, string $binding, string $cache): bool
    {
        if (!is_file($cache) || (int) @filemtime($cache) !== self::RETIRED) {
            return false;
        }
        if (time() - (int) @filectime($cache) >= self::RETIRED_TTL) {
            return @unlink($cache);
        }
        $app->instance($binding, false);

        return true;
    }

    /**
     * @return bool true se o cache estava velho (apagado ou não)
     */
    public static function forgetStale(Application $app): bool
    {
        try {
            self::skipRetired($app, 'events.cached', $app->getCachedEventsPath());

            $cache = $app->getCachedRoutesPath();
            if (self::skipRetired($app, 'routes.cached', $cache)) {
                return true;
            }
            if (!is_file($cache)) {
                return false;
            }

            $reason = self::staleReason($app, $cache);
            if ($reason === null) {
                return false;
            }

            $removed = @unlink($cache);
            // Vale mesmo sem permissão para apagar, e mesmo se alguém já
            // perguntou `routesAreCached()` (o Laravel guarda a resposta).
            $app->instance('routes.cached', false);
            try {
                logger()->warning(
                    $removed
                        ? '[mad] cache de rotas desatualizado removido: ' . $reason . '. Para refazer: php artisan mad:route:cache.'
                        : '[mad] cache de rotas desatualizado (' . $reason . ') e sem permissão para remover: ignorado neste pedido. Apague bootstrap/cache/' . basename($cache) . ' (ou rode "php artisan route:clear").'
                );
            } catch (\Throwable) {
                // sem log, sem problema
            }

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function staleReason(Application $app, string $cache): ?string
    {
        $builtAt = (int) @filemtime($cache);
        foreach (self::sources($app) as $file) {
            if ((int) @filemtime($file) > $builtAt) {
                return str_replace($app->basePath() . DIRECTORY_SEPARATOR, '', $file) . ' é mais novo que o cache';
            }
        }

        $mark = self::readMarker($cache);
        if ($mark === null) {
            return 'gerado por uma versão anterior do framework, com a lista incompleta';
        }

        return $mark === self::marker($app) ? null : 'a versão do framework ou a configuração mudou';
    }

    /** Última linha do arquivo do cache: versão do framework e impressão da configuração. */
    public static function marker(Application $app): string
    {
        return self::MARK . MadFramework::version() . ':' . self::fingerprint($app);
    }

    /**
     * Impressão do que decide quais rotas existem. Calculada no `register()` do
     * MadServiceProvider e guardada: depois disso outros providers podem mexer
     * no config, e quem gera o cache só chega lá com o app inteiro de pé.
     */
    public static function fingerprint(Application $app): string
    {
        if (! $app->bound(self::FINGERPRINT)) {
            $config = $app->bound('config') ? $app['config'] : null;
            $app->instance(self::FINGERPRINT, hash('xxh128', (string) json_encode([
                $config?->get('app.env'),
                $config?->get('app.locale'),
                $config?->get('app.fallback_locale'),
                $config?->get('mad'),
            ], JSON_PARTIAL_OUTPUT_ON_ERROR)));
        }

        return $app->make(self::FINGERPRINT);
    }

    /** Lê só o fim do arquivo: ele tem centenas de KB e isto roda em todo pedido. */
    private static function readMarker(string $cache): ?string
    {
        $tail = @file_get_contents($cache, false, null, max(0, (int) @filesize($cache) - 200));
        $pos  = is_string($tail) ? strrpos($tail, self::MARK) : false;

        return $pos === false ? null : trim(substr($tail, $pos));
    }

    /**
     * Os arquivos que definem as rotas: o que o cache resume.
     *
     * @return list<string>
     */
    private static function sources(Application $app): array
    {
        // routes/modules/*.php é onde ficam as telas (as geradas inclusive).
        $files = array_merge(
            glob($app->basePath('routes') . '/*.php') ?: [],
            glob($app->basePath('routes') . '/*/*.php') ?: [],
            glob($app->configPath() . '/*.php') ?: [],
            [$app->bootstrapPath('app.php'), $app->bootstrapPath('providers.php'), $app->environmentFilePath()],
        );
        foreach ([$app->langPath(), $app->basePath('app/lang')] as $lang) {
            $files = array_merge($files, glob($lang . '/*/routes.php') ?: []);
        }

        // O framework instalado: rota nova ou slug novo chega com uma versão nova.
        $version = dirname(__DIR__, 3) . '/VERSION';
        if (is_file($version)) {
            $files[] = $version;
        }

        return $files;
    }
}
