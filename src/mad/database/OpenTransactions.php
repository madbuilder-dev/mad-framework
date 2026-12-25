<?php

declare(strict_types=1);

namespace Mad\Database;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDO;
use Throwable;

/**
 * O nível de transação de cada conexão antes de uma ferramenta de IA começar.
 * Se ela falhar, só o que ela abriu é desfeito, e a ferramenta seguinte não
 * grava dentro da transação que ficou aberta. A transação de quem chamou o
 * agente volta ao ponto em que estava, sem ser fechada.
 *
 * Só olha conexão já aberta: nada aqui conecta a um banco. Conexão que a
 * ferramenta abriu não está na anotação e conta como nível zero.
 */
final class OpenTransactions
{
    /** @var \SplObjectStorage<Connection, array{int, bool}> nível do Laravel e transação aberta direto no PDO */
    private \SplObjectStorage $before;

    private function __construct()
    {
        $this->before = new \SplObjectStorage();
        foreach (DB::getConnections() as $connection) {
            $this->before[$connection] = [$connection->transactionLevel(), self::openOnPdo($connection)];
        }
    }

    public static function mark(): self
    {
        return new self();
    }

    /**
     * Roda e, se falhar, desfaz o que ficou aberto. `$failed` diz se um
     * resultado devolvido sem exceção também é falha (quem segura o erro e
     * responde com um texto).
     *
     * @template T
     * @param  Closure(): T          $run
     * @param  (Closure(T): bool)|null $failed
     * @return T
     *
     * @throws UnclosedTransactionException não deu para desfazer
     */
    public static function guard(Closure $run, ?Closure $failed = null): mixed
    {
        $open = self::mark();
        try {
            $result = $run();
        } catch (UnclosedTransactionException $e) {
            throw $e;
        } catch (Throwable $e) {
            $open->undo($e);

            throw $e;
        }
        if ($failed !== null && $failed($result)) {
            $open->undo();
        }

        return $result;
    }

    /** @throws UnclosedTransactionException alguma conexão não voltou ao que era */
    public function undo(?Throwable $cause = null): void
    {
        $connections = new \SplObjectStorage();
        $connections->addAll($this->before);
        foreach (DB::getConnections() as $connection) {
            $connections->offsetExists($connection) || $connections->offsetSet($connection, [0, false]);
        }

        $undone = [];
        $stuck  = [];
        foreach ($connections as $connection) {
            [$level, $onPdo] = $connections[$connection];
            try {
                if ($connection->transactionLevel() > $level) {
                    $connection->rollBack($level);
                    $undone[] = $connection->getName();
                }
                if (! $onPdo && self::openOnPdo($connection)) {
                    $connection->getRawPdo()->rollBack();
                    $undone[] = $connection->getName();
                }
            } catch (Throwable) {
                // O que vale é o estado em que a conexão ficou, conferido abaixo.
            }
            if ($connection->transactionLevel() !== $level
                || self::openOnPdo($connection) !== $onPdo
                || ($level > 0 && ! self::usable($connection))) {
                $stuck[] = $connection->getName();
            }
        }

        if ($undone !== []) {
            Log::warning('[ai-tool] transação aberta por ferramenta que falhou, desfeita em: ' . implode(', ', array_unique($undone)));
        }
        if ($stuck !== []) {
            Log::error('[ai-tool] não deu para voltar a transação ao ponto anterior em: ' . implode(', ', array_unique($stuck)));

            throw new UnclosedTransactionException('Não foi possível desfazer uma gravação incompleta. A conversa foi interrompida.', 0, $cause);
        }
    }

    /** Transação aberta por fora do Laravel, que mostra nível zero. */
    private static function openOnPdo(Connection $connection): bool
    {
        // Em conexões que dividem o PDO, a transação pode ser de outra do grupo.
        $physical = method_exists($connection, 'physicalConnection') ? $connection->physicalConnection() : null;
        $pdo      = $connection->getRawPdo();

        return $pdo instanceof PDO
            && $connection->transactionLevel() === 0
            && ($physical === null || $physical->transactions === 0)
            && $pdo->inTransaction();
    }

    /**
     * A transação de quem chamou ainda existe e aceita comandos? No PostgreSQL,
     * uma consulta com erro deixa a transação inteira recusando comandos até
     * voltar a um ponto salvo: sem esse ponto, o COMMIT dela não gravaria nada.
     */
    private static function usable(Connection $connection): bool
    {
        $pdo = $connection->getRawPdo();
        if (! $pdo instanceof PDO || ! $pdo->inTransaction()) {
            return false;
        }
        try {
            return $connection->getDriverName() !== 'pgsql' || $pdo->query('SELECT 1') !== false;
        } catch (Throwable) {
            return false;
        }
    }
}
