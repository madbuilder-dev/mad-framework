<?php

declare(strict_types=1);

namespace Mad\Database;

use Closure;
use Illuminate\Database\Connection;
use PDO;

/**
 * A conexão de verdade (uma no servidor) que várias conexões do config dividem.
 *
 * As conexões lógicas ({@see SharesPhysicalConnection}) apontam por referência
 * para `$pdo` e `$transactions` daqui: o nível da transação é um só. `$frames`
 * diz de quem é cada nível, para o commit de uma não confirmar o trabalho da
 * outra pela metade.
 *
 * @internal
 */
final class PhysicalConnection
{
    /** Conexão que está sendo AVISADA do fim da transação de outra ({@see isAnnouncement()}). */
    private static ?Connection $announcing = null;

    /** @var PDO|Closure|null aberta, por abrir, ou sem ninguém usando */
    public PDO|Closure|null $pdo;

    public int $transactions = 0;

    /** @var list<SharedFrame> um por nível aberto; o índice é o nível - 1 */
    public array $frames = [];

    /** @var array<int, Connection> quem rodou algo na transação aberta */
    public array $participants = [];

    /** @var \WeakMap<Connection, true> conexões lógicas ligadas a esta */
    private \WeakMap $members;

    /** @param string $key identifica o grupo no controle de transações do Laravel */
    public function __construct(public readonly string $key, public readonly Closure $connector)
    {
        $this->pdo = $connector;
        $this->members = new \WeakMap();
    }

    public function join(Connection $connection): void
    {
        $this->members[$connection] = true;
        $this->pdo ??= $this->connector;
    }

    /** Sem mais ninguém, a conexão com o servidor fecha. */
    public function forget(Connection $connection): void
    {
        unset($this->members[$connection], $this->participants[spl_object_id($connection)]);
        if (count($this->members) === 0) {
            $this->renew();
            $this->pdo = null;
        }
    }

    /** A atual se perdeu (ou foi pedida outra): a próxima consulta abre uma nova, para todas. */
    public function renew(): void
    {
        $this->truncate(0);
        $this->transactions = 0;
        $this->participants = [];
        $this->pdo = $this->connector;
    }

    public function top(): ?SharedFrame
    {
        return $this->frames === [] ? null : $this->frames[array_key_last($this->frames)];
    }

    /** Há transação aberta por outra que não `$connection`? */
    public function hasForeignFrame(Connection $connection): bool
    {
        foreach ($this->frames as $frame) {
            if ($frame->owner !== $connection) {
                return true;
            }
        }

        return false;
    }

    /** Os níveis acima de `$level` foram desfeitos no servidor. */
    public function truncate(int $level, ?Connection $by = null): void
    {
        while (count($this->frames) > $level) {
            $frame = array_pop($this->frames);
            $frame->cancelled = $frame->owner !== $by;
        }
    }

    public function participates(Connection $connection): bool
    {
        return isset($this->participants[spl_object_id($connection)]);
    }

    public function enlist(Connection $connection): void
    {
        $this->participants[spl_object_id($connection)] = $connection;
    }

    /**
     * A transação acabou: todas do grupo, menos quem a encerrou. Também as que
     * não rodaram nada nela: o `transactionLevel()` delas contava como aberta, e
     * quem viu isso ficou esperando o fim (o carimbo do MadCache, por exemplo).
     *
     * @return list<Connection>
     */
    public function endTransaction(Connection $by): array
    {
        $this->participants = [];
        $out = [];
        foreach ($this->members as $member => $_) {
            if ($member !== $by) {
                $out[] = $member;
            }
        }

        return $out;
    }

    /** @param Closure(): void $fire */
    public static function announceTo(Connection $connection, Closure $fire): void
    {
        $previous = self::$announcing;
        self::$announcing = $connection;
        try {
            $fire();
        } finally {
            self::$announcing = $previous;
        }
    }

    /**
     * O evento de commit/rollback é só o aviso de que a transação dividida
     * acabou, sem um `beginTransaction` correspondente nesta conexão? Quem conta
     * início e fim aos pares tem de pular; quem espera o nível 0, não.
     */
    public static function isAnnouncement(Connection $connection): bool
    {
        return self::$announcing === $connection;
    }
}
