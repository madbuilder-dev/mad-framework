<?php

namespace Mad\Console;

use Illuminate\Foundation\Console\RouteCacheCommand;
use Illuminate\Routing\RouteCollection;
use Mad\Routing\MadRoutes;
use Mad\Support\MadRouteCacheGuard;

/**
 * `php artisan route:cache` (e o `optimize`, que o chama) para um app MAD.
 *
 * O arquivo do Laravel guarda só as rotas. As do MadRoutes deixam mais coisa na
 * memória ao registrar (classe → endereço, herança de permissão, páginas do
 * site), e com o cache os arquivos de rota não rodam. Por isso o arquivo ganha,
 * no fim, a reposição desses mapas e a marca que o {@see MadRouteCacheGuard}
 * confere a cada pedido.
 *
 * Para publicar com segurança use o `mad:route:cache` ({@see RouteCacheVerifiedCommand}).
 */
class MadRouteCacheCommand extends RouteCacheCommand
{
    protected function buildRouteCacheFile(RouteCollection $routes)
    {
        // app() aqui é o app novo, o que montou estas rotas.
        return rtrim(parent::buildRouteCacheFile($routes))
            . "\n\n\\" . MadRoutes::class . '::restoreState(' . var_export(MadRoutes::exportState(), true) . ");\n\n"
            . MadRouteCacheGuard::marker(app()) . "\n";
    }
}
