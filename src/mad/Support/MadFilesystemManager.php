<?php

declare(strict_types=1);

namespace Mad\Support;

use Illuminate\Filesystem\FilesystemManager;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter;

/**
 * Gerente dos discos do app: todo disco (local, S3, FTP, com prefixo, o do
 * `Storage::fake`) nasce em `createFlysystem`, e aqui ganha a regra de
 * {@see StoredNameFilesystem} para arquivo gravado com nome fora de UTF-8.
 */
class MadFilesystemManager extends FilesystemManager
{
    /** O mesmo gerente, com os drivers que o app já tinha registrado. */
    public static function from(FilesystemManager $manager, $app): self
    {
        $new = new self($app);
        $new->customCreators = $manager->customCreators;
        $new->disks = $manager->disks;

        return $new;
    }

    protected function createFlysystem(FilesystemAdapter $adapter, array $config)
    {
        $made = parent::createFlysystem($adapter, $config);

        // O Laravel monta o adaptador (só leitura, prefixo), as opções e a regra de caminho: valem os dele.
        [$adapter, $options, $rule] = (fn (): array => [$this->adapter, $this->config->toArray(), $this->pathNormalizer])->bindTo($made, Filesystem::class)();

        return new StoredNameFilesystem($adapter, $options, $rule);
    }
}
