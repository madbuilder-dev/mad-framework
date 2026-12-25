<?php

namespace Mad\Grid;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Support\Facades\DB;

/**
 * A transação do app em andamento, vista pela contagem da linha expansível
 * (fórum #659): a tela de dentro não a alcança e um erro na contagem não a
 * derruba.
 *
 * @internal
 */
final class RowCountTransactions
{
    /** Roda `$fn` depois de um ponto de retorno; se ela falhar, o banco volta a ele. */
    public static function around(\Closure $fn): mixed
    {
        $saved = [];
        foreach (DB::getConnections() as $conn) {
            if ($conn->transactionLevel() > 0) {
                self::save($conn, 'mad_row_count');
                $saved[] = $conn;
            }
        }
        try {
            return $fn();
        } catch (\Throwable $e) {
            RowCountNotRestored::unless(array_map(
                static fn (Connection $conn): \Closure => static fn () => self::back($conn, 'mad_row_count'),
                $saved,
            ));

            throw $e;
        }
    }

    /**
     * Para a tela de dentro não há transação aberta, como num pedido só dela:
     * `rollBack()` e `commit()` não têm o que encerrar, e pedir `afterCommit()`
     * encerra a contagem: ele correria agora ou depois do commit de fora.
     * Devolve quem desfaz: o banco volta ao ponto de retorno. O que a tela abriu
     * e não fechou é com {@see RowCountConnections}, que roda antes.
     */
    public static function hide(RowCountGuard $guard): \Closure
    {
        $undo = [];
        $show = static function () use (&$undo): void {
            RowCountNotRestored::unless(array_reverse($undo));
        };
        $deny = new class($guard) extends DatabaseTransactionsManager {
            public function __construct(private readonly RowCountGuard $guard)
            {
                parent::__construct();
            }

            public function addCallback($callback)
            {
                $this->guard->refuse('ação depois do commit', true);
            }
        };
        try {
            foreach (DB::getConnections() as $conn) {
                $own    = self::manager($conn, $deny);
                $undo[] = static fn () => self::manager($conn, $own);
                $level  = $conn->transactionLevel();
                if ($level > 0) {
                    self::save($conn, 'mad_row_count_screen');
                    $undo[] = static fn () => self::back($conn, 'mad_row_count_screen');
                    self::setLevel($conn, 0);
                    $undo[] = static fn () => self::setLevel($conn, $level);
                }
            }
            $app     = \Illuminate\Container\Container::getInstance();
            $manager = $app->bound('db.transactions') ? $app->make('db.transactions') : null;
            if ($manager instanceof DatabaseTransactionsManager) {
                $undo[] = self::emptyManager($manager);
            }
        } catch (\Throwable $e) {
            $show();   // parou no meio: nenhuma conexão fica no nível 0

            throw $e;
        }

        return $show;
    }

    private static function save(Connection $conn, string $name): void
    {
        $grammar = $conn->getQueryGrammar();
        if (!$grammar->supportsSavepoints()) {
            throw new RowCountRefused('o banco não tem ponto de retorno');
        }
        try {
            $conn->getPdo()->exec($grammar->compileSavepoint($name));
        } catch (\PDOException) {
            throw new RowCountRefused('a transação em andamento já tem erro');
        }
    }

    private static function back(Connection $conn, string $name): void
    {
        $conn->getPdo()->exec($conn->getQueryGrammar()->compileSavepointRollBack($name));
    }

    private static function setLevel(Connection $conn, int $level): void
    {
        \Closure::bind(function () use ($level): void {
            $this->transactions = $level;
        }, $conn, Connection::class)();
    }

    /** Troca quem cuida do `afterCommit()` da conexão e devolve o de antes. */
    private static function manager(Connection $conn, ?DatabaseTransactionsManager $new): ?DatabaseTransactionsManager
    {
        return \Closure::bind(function () use ($new): ?DatabaseTransactionsManager {
            $old = $this->transactionsManager;
            $this->transactionsManager = $new;

            return $old;
        }, $conn, Connection::class)();
    }

    /** O que está à espera do commit de fora sai da vista da tela, e volta depois. */
    private static function emptyManager(DatabaseTransactionsManager $manager): \Closure
    {
        return \Closure::bind(function (): \Closure {
            $kept = [$this->committedTransactions, $this->pendingTransactions, $this->currentTransaction];
            $this->committedTransactions = $kept[0]->make();
            $this->pendingTransactions   = $kept[1]->make();
            $this->currentTransaction    = [];

            return function () use ($kept): void {
                [$this->committedTransactions, $this->pendingTransactions, $this->currentTransaction] = $kept;
            };
        }, $manager, DatabaseTransactionsManager::class)();
    }
}
