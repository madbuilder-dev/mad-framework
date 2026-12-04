<?php

namespace Mad\Console;

use Illuminate\Foundation\Console\ViewClearCommand;
use Mad\Support\MadFramework;

/**
 * `php artisan view:clear` (e o `optimize:clear`, que o chama) limpando também
 * o cache das telas `<mad-*>` (fórum #407).
 *
 * As telas do app são compiladas pelo MadBlade num cache próprio,
 * `storage/framework/mad-blade/v<versão do framework>/`, que o `view:clear`
 * do Laravel não alcança: o deploy rodava `view:clear` e a tela velha
 * continuava no ar. Aqui sai a pasta inteira (todas as versões: as antigas
 * são lixo de updates anteriores), menos as pastas da versão em uso, que ficam
 * vazias: os pedidos em andamento gravam nelas (fórum #479). Arquivo que o
 * usuário do comando não pode apagar (criado pelo servidor web) fica, sem
 * derrubar o comando; o console avisa quantos ficaram.
 */
class MadViewClearCommand extends ViewClearCommand
{
    public function handle()
    {
        $this->clearMadBlade();

        return parent::handle();
    }

    private function clearMadBlade(): void
    {
        $dir = storage_path('framework/mad-blade');
        if (! $this->files->isDirectory($dir)) {
            return;
        }

        $left = $this->purge($dir, 'v'.MadFramework::version());
        if ($left > 0) {
            $this->components->warn("Cache das telas (MadBlade): {$left} arquivo(s) sem permissão para apagar em storage/framework/mad-blade.");

            return;
        }
        $this->components->info('Cache das telas (MadBlade) limpo.');
    }

    /**
     * Apaga os arquivos e as pastas de `$dir` (ela fica), menos as pastas de
     * `$keep`. Devolve quantos não deu para apagar: conta na hora, porque com o
     * app em uso os pedidos já estão gravando os compilados novos.
     */
    private function purge(string $dir, ?string $keep, bool $keepDirs = false): int
    {
        try {
            $items = iterator_to_array(new \FilesystemIterator($dir), false);
        } catch (\UnexpectedValueException) {
            return is_dir($dir) ? 1 : 0; // sem permissão de leitura; ou outra limpeza já apagou
        }

        $left = 0;
        foreach ($items as $item) {
            $path = $item->getPathname();
            if (is_dir($path) && ! is_link($path)) {
                $keepSub = $keepDirs || $item->getFilename() === $keep;
                $left += $this->purge($path, null, $keepSub);
                if (! $keepSub) {
                    @rmdir($path);
                }
            } elseif (! @unlink($path)) {
                clearstatcache(true, $path);
                $left += (int) file_exists($path);
            }
        }

        return $left;
    }
}
