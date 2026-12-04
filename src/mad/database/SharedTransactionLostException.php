<?php

declare(strict_types=1);

namespace Mad\Database;

use RuntimeException;

/**
 * A transação desta conexão foi desfeita por outra que divide a mesma conexão
 * com o banco (`mad.shared_connections`). Nada do que foi gravado nela valeu:
 * chame `rollBack()` e refaça.
 */
class SharedTransactionLostException extends RuntimeException
{
    public static function on(?string $connection): self
    {
        return new self("A transação da conexão [{$connection}] foi desfeita pelo rollback de outra conexão que divide o mesmo banco (mad.shared_connections). Nada dela foi gravado.");
    }
}
