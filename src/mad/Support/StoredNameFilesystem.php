<?php

declare(strict_types=1);

namespace Mad\Support;

use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\PathNormalizer;

/**
 * Disco que ainda acha o arquivo gravado com nome fora de UTF-8 (sistema antigo,
 * importação): ler, listar, excluir e a origem de copiar e mover usam o caminho
 * como está gravado. O caminho que nasce (gravar, criar pasta, destino de copiar e
 * mover) segue a regra da biblioteca. Caminho em UTF-8 não muda em nada.
 */
class StoredNameFilesystem extends Filesystem
{
    /**
     * @param array<string, mixed> $config
     * @param PathNormalizer       $rule   a regra de caminho da biblioteca
     */
    public function __construct(FilesystemAdapter $adapter, array $config, private readonly PathNormalizer $rule)
    {
        parent::__construct($adapter, $config, new StoredPathNormalizer($rule));
    }

    public function write(string $location, string $contents, array $config = []): void
    {
        parent::write($this->newPath($location), $contents, $config);
    }

    public function writeStream(string $location, $contents, array $config = []): void
    {
        parent::writeStream($this->newPath($location), $contents, $config);
    }

    public function createDirectory(string $location, array $config = []): void
    {
        parent::createDirectory($this->newPath($location), $config);
    }

    public function move(string $source, string $destination, array $config = []): void
    {
        parent::move($source, $this->newPath($destination), $config);
    }

    public function copy(string $source, string $destination, array $config = []): void
    {
        parent::copy($source, $this->newPath($destination), $config);
    }

    private function newPath(string $path): string
    {
        return $this->rule->normalizePath($path);
    }
}
