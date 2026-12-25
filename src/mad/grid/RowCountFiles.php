<?php

namespace Mad\Grid;

use Illuminate\Filesystem\Filesystem;

/**
 * O `File` que a tela de dentro enxerga enquanto a linha expansível conta: lê, e
 * recusa antes de gravar (fórum #659).
 *
 * @internal
 */
final class RowCountFiles extends Filesystem
{
    /** Métodos que gravam, em minúsculas: a leitura do código da tela usa a mesma lista. */
    public const WRITES = [
        'put', 'replace', 'replaceinfile', 'prepend', 'append', 'chmod', 'delete', 'move', 'copy', 'link', 'relativelink',
        'makedirectory', 'movedirectory', 'copydirectory', 'deletedirectory', 'deletedirectories', 'cleandirectory',
    ];

    public function __construct(private readonly RowCountGuard $guard)
    {
    }

    public function put($path, $contents, $lock = false)
    {
        $this->guard->refuse('arquivo', true);
    }

    public function replace($path, $content, $mode = null)
    {
        $this->guard->refuse('arquivo', true);
    }

    public function replaceInFile($search, $replace, $path)
    {
        $this->guard->refuse('arquivo', true);
    }

    public function prepend($path, $data)
    {
        $this->guard->refuse('arquivo', true);
    }

    public function append($path, $data, $lock = false)
    {
        $this->guard->refuse('arquivo', true);
    }

    public function chmod($path, $mode = null)
    {
        // Sem o modo é leitura.
        return $mode ? $this->guard->refuse('arquivo', true) : parent::chmod($path);
    }

    public function delete($paths)
    {
        $this->guard->refuse('arquivo', true);
    }

    public function move($path, $target)
    {
        $this->guard->refuse('arquivo', true);
    }

    public function copy($path, $target)
    {
        $this->guard->refuse('arquivo', true);
    }

    public function link($target, $link)
    {
        $this->guard->refuse('arquivo', true);
    }

    public function relativeLink($target, $link)
    {
        $this->guard->refuse('arquivo', true);
    }

    public function makeDirectory($path, $mode = 0755, $recursive = false, $force = false)
    {
        $this->guard->refuse('arquivo', true);
    }

    public function moveDirectory($from, $to, $overwrite = false)
    {
        $this->guard->refuse('arquivo', true);
    }

    public function copyDirectory($directory, $destination, $options = null)
    {
        $this->guard->refuse('arquivo', true);
    }

    public function deleteDirectory($directory, $preserve = false)
    {
        $this->guard->refuse('arquivo', true);
    }

    public function deleteDirectories($directory)
    {
        $this->guard->refuse('arquivo', true);
    }

    public function cleanDirectory($directory)
    {
        $this->guard->refuse('arquivo', true);
    }
}
