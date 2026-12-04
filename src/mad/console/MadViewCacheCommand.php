<?php

namespace Mad\Console;

use Illuminate\Foundation\Console\ViewCacheCommand;
use Mad\View\MadBlade;

/**
 * `php artisan view:cache` (e o `optimize`, que o chama) preparando as telas
 * do jeito que o app as abre.
 *
 * As telas do app são compiladas pelo MadBlade, num cache próprio e com as tags
 * dele (`<x-page-header>`, `<mad-*>`). O `view:cache` do Laravel passava tudo
 * pelo compilador comum: parava na primeira tela do MadBlade ("Unable to locate
 * a class or view for component [page-header]", tela de logs) e derrubava o
 * `optimize` inteiro. E o que ele compilava ia para um cache que essas telas
 * não leem.
 *
 * Aqui as pastas do MadBlade passam pelo compilador dele, e o cache das telas
 * fica pronto, e as do Laravel pelo dele, como antes. Tela que só o MadBlade
 * entende não é erro para o compilador do Laravel; erro de verdade, em
 * qualquer um dos dois, continua parando o comando.
 */
class MadViewCacheCommand extends ViewCacheCommand
{
    public function handle()
    {
        $this->callSilent('view:clear');

        $mad = [];
        foreach (MadBlade::viewPaths() as $path) {
            if (! is_dir($path)) {
                continue;
            }
            foreach ($this->bladeFilesIn([$path]) as $file) {
                // Escrito como a busca da abertura monta: o nome do compilado sai dele.
                $view = rtrim($path, '/\\').'/'.str_replace('\\', '/', $file->getRelativePathname());
                MadBlade::precompile($view);
                $mad[(string) $file->getRealPath()] = true;
            }
        }

        $compiler = $this->laravel['view']->getEngineResolver()->resolve('blade')->getCompiler();
        $this->paths()->each(function ($path) use ($compiler, $mad) {
            foreach ($this->bladeFilesIn([$path]) as $file) {
                try {
                    $compiler->compile($file->getRealPath());
                } catch (\Throwable $e) {
                    if (! isset($mad[(string) $file->getRealPath()])) {
                        throw $e;
                    }
                }
            }
        });

        $this->newLine();
        $this->components->info('Blade templates cached successfully ('.count($mad).' MadBlade).');
    }
}
