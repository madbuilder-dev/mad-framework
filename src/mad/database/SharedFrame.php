<?php

declare(strict_types=1);

namespace Mad\Database;

use Illuminate\Database\Connection;

/**
 * Um nível da transação dividida: quem o abriu e o que houve com ele.
 *
 * @internal
 */
final class SharedFrame
{
    /** O dono confirmou, mas há um nível de outra conexão aberto por cima: vale quando aquele fechar. */
    public bool $done = false;

    /** Desfeito junto com a transação de outra conexão. */
    public bool $cancelled = false;

    public function __construct(public readonly Connection $owner, public readonly int $level)
    {
    }
}
