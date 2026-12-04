<?php

declare(strict_types=1);

namespace Mad\Database;

use Illuminate\Database\DatabaseTransactionsManager;

/**
 * O controle de `afterCommit` do Laravel separa as transações pelo nome da
 * conexão. Para as que dividem a conexão com o banco, a transação é uma só:
 * aqui o nome vira o do grupo, e o resto vai para o controle de verdade. Assim
 * o `afterCommit` de uma espera o commit que de fato grava.
 *
 * @internal
 */
final class SharedTransactionsManager extends DatabaseTransactionsManager
{
    public function __construct(public readonly DatabaseTransactionsManager $inner, private readonly string $key)
    {
        parent::__construct();
    }

    public function begin($connection, $level)
    {
        $this->inner->begin($this->key, $level);
    }

    public function commit($connection, $levelBeingCommitted, $newTransactionLevel)
    {
        return $this->inner->commit($this->key, $levelBeingCommitted, $newTransactionLevel);
    }

    public function stageTransactions($connection, $levelBeingCommitted)
    {
        $this->inner->stageTransactions($this->key, $levelBeingCommitted);
    }

    public function rollback($connection, $newTransactionLevel)
    {
        $this->inner->rollback($this->key, $newTransactionLevel);
    }

    public function addCallback($callback)
    {
        return $this->inner->addCallback($callback);
    }

    public function addCallbackForRollback($callback)
    {
        return $this->inner->addCallbackForRollback($callback);
    }

    public function callbackApplicableTransactions()
    {
        return $this->inner->callbackApplicableTransactions();
    }

    public function afterCommitCallbacksShouldBeExecuted($level)
    {
        return $this->inner->afterCommitCallbacksShouldBeExecuted($level);
    }

    public function getPendingTransactions()
    {
        return $this->inner->getPendingTransactions();
    }

    public function getCommittedTransactions()
    {
        return $this->inner->getCommittedTransactions();
    }
}
