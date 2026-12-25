<?php

declare(strict_types=1);

namespace Mad\Support;

use League\Flysystem\CorruptedPathDetected;
use League\Flysystem\PathNormalizer;
use League\Flysystem\PathTraversalDetected;

/**
 * Caminho de arquivo que já está no disco. Em UTF-8 vale a regra da biblioteca,
 * sem mudança. Fora de UTF-8 os bytes ficam como estão, e continuam recusados o
 * byte nulo, o caractere de controle e qualquer `..`.
 */
final class StoredPathNormalizer implements PathNormalizer
{
    /** @param PathNormalizer $rule a regra da biblioteca */
    public function __construct(private readonly PathNormalizer $rule)
    {
    }

    public function normalizePath(string $path): string
    {
        if (mb_check_encoding($path, 'UTF-8')) {
            return $this->rule->normalizePath($path);
        }

        // Os bytes de controle, e depois os caracteres invisíveis das partes que são UTF-8.
        if (preg_match('/[\x00-\x1F\x7F]/', $path) !== 0 || preg_match('/\p{C}/u', mb_scrub($path, 'UTF-8')) !== 0) {
            throw CorruptedPathDetected::forPath($path);
        }

        $parts = array_filter(explode('/', str_replace('\\', '/', $path)), static fn (string $part): bool => $part !== '' && $part !== '.');
        if (in_array('..', $parts, true)) {
            throw PathTraversalDetected::forPath($path);
        }

        return implode('/', $parts);
    }
}
