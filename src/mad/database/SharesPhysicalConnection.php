<?php

declare(strict_types=1);

namespace Mad\Database;

use Closure;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * Conexão lógica que pode dividir a conexão com o banco com outras do config
 * (`mad.shared_connections`, montado pelo {@see MadDatabaseManager}). Fora de um
 * grupo se comporta como a do Laravel.
 *
 * Cada conexão segue sendo um objeto, com nome, eventos e log próprios; o que se
 * divide é o PDO ({@see PhysicalConnection}), e só enquanto ninguém do grupo tem
 * transação aberta. A transação é só de quem a abriu: com ela aberta, outra
 * conexão do grupo que rode qualquer comando ou abra a própria transação sai do
 * grupo e segue na própria conexão com o servidor, como sem a chave. Assim o
 * que ela grava (cache, trava, fila, log, sessão) vale na hora para os outros
 * processos e não some no rollback alheio.
 *
 * Antes (5.380.0) a de fora entrava na transação aberta. Um processo que
 * esperava outro (a rota do próprio app chamada por HTTP) gravar a linha que
 * ela tinha tocado travava os dois até o Postgres derrubar a conexão parada
 * com transação aberta (`idle_in_transaction_session_timeout`): "no connection
 * to the server" no rollback.
 *
 * Também sai do grupo quem usa o PDO cru com a transação de outra aberta.
 * Os ramos que tratam níveis de donos diferentes no mesmo PDO (SAVEPOINT de
 * quem não é dono, {@see SharedTransactionLostException}) ficam para o objeto
 * antigo depois de um purge e para a conexão que caiu no meio da transação.
 *
 * @mixin \Illuminate\Database\Connection
 */
trait SharesPhysicalConnection
{
    private ?PhysicalConnection $physical = null;

    /** @var list<SharedFrame> níveis abertos por esta conexão; os desfeitos por outra ficam até ela saber */
    private array $ownFrames = [];

    /** A chamada ao PDO é do próprio Laravel (consulta, begin, commit)? */
    private bool $internal = false;

    public function physicalConnection(): ?PhysicalConnection
    {
        return $this->physical;
    }

    public function joinPhysical(PhysicalConnection $physical): void
    {
        if ($this->physical === $physical) {
            return;
        }
        if ($this->physical !== null) {
            $this->leavePhysical(null);
        }
        $physical->join($this);
        $this->physical = $physical;
        $this->pdo = &$physical->pdo;
        $this->transactions = &$physical->transactions;
        $this->setTransactionManager($this->transactionsManager);
    }

    /** Volta a ter a própria conexão. Transação aberta por ela é desfeita, como ao desconectar. */
    private function leavePhysical(mixed $pdo): void
    {
        $physical = $this->physical;
        foreach ($this->ownFrames as $frame) {
            if ($frame->cancelled) {
                continue;
            }
            try {
                $this->rollBack($frame->level - 1);
            } catch (Throwable) {
                if ($frame->level === 1) {
                    $physical->renew();
                }
            }
            break;
        }

        $this->physical = null;
        $this->ownFrames = [];
        $level = 0;
        $this->pdo = &$pdo;
        $this->transactions = &$level;
        if ($this->transactionsManager instanceof SharedTransactionsManager) {
            $this->transactionsManager = $this->transactionsManager->inner;
        }
        $physical->forget($this);
    }

    public function setTransactionManager($manager)
    {
        if ($this->physical !== null && $manager instanceof DatabaseTransactionsManager) {
            $manager = new SharedTransactionsManager(
                $manager instanceof SharedTransactionsManager ? $manager->inner : $manager,
                $this->physical->key,
            );
        }

        return parent::setTransactionManager($manager);
    }

    // ─── PDO ──────────────────────────────────────────────────────────────

    public function setPdo($pdo)
    {
        if ($this->physical === null) {
            return parent::setPdo($pdo);
        }
        // Outra conexão (ou nenhuma, no disconnect/purge): só esta sai.
        if ($pdo !== $this->physical->pdo) {
            $this->leavePhysical($pdo);
        }

        return $this;
    }

    public function getPdo()
    {
        // Quem pede o PDO cru faz com ele o que quiser (criar tabela, abrir
        // transação, engolir erro), sem passar pelas proteções daqui. Com a
        // transação de outra aberta, usa a própria conexão, como sem o grupo.
        if ($this->physical !== null && ! $this->internal && $this->physical->transactions > 0
            && ! $this->physical->participates($this)) {
            $this->leavePhysical($this->physical->connector);
        }

        return parent::getPdo();
    }

    public function reconnect()
    {
        if ($this->physical === null) {
            return parent::reconnect();
        }
        $this->physical->renew();

        return $this;
    }

    /**
     * A transação aberta é de outra conexão do grupo e esta não tem nível nela:
     * segue na própria conexão com o servidor, fora da transação alheia.
     */
    private function stayOutOfForeignTransaction(): void
    {
        $physical = $this->physical;
        if ($physical !== null && $physical->transactions > 0 && $this->ownFrames === []
            && $physical->hasForeignFrame($this)) {
            $this->leavePhysical($physical->connector);
        }
    }

    private function internally(Closure $callback): mixed
    {
        $previous = $this->internal;
        $this->internal = true;
        try {
            return $callback();
        } finally {
            $this->internal = $previous;
        }
    }

    // ─── Consultas ────────────────────────────────────────────────────────

    protected function run($query, $bindings, Closure $callback)
    {
        if (! $this->pretending()) {
            $this->stayOutOfForeignTransaction();
        }
        if ($this->physical !== null && ! $this->pretending()) {
            $this->assertTransactionAlive();
            $this->keepForeignTransactionWhole((string) $query);
        }

        return parent::run($query, $bindings, $callback);
    }

    protected function runQueryCallback($query, $bindings, Closure $callback)
    {
        $physical = $this->physical;
        if ($physical === null) {
            return parent::runQueryCallback($query, $bindings, $callback);
        }

        return $this->internally(function () use ($physical, $query, $bindings, $callback) {
            if ($physical->transactions === 0 || $this->pretending()) {
                return parent::runQueryCallback($query, $bindings, $callback);
            }
            $physical->enlist($this);

            if ($this->getDriverName() === 'pgsql') {
                return parent::runQueryCallback($query, $bindings, $physical->top()?->owner === $this
                    ? $callback
                    : $this->insideSavepoint($callback));
            }

            try {
                return parent::runQueryCallback($query, $bindings, $callback);
            } catch (QueryException $e) {
                // No deadlock (1213) o MySQL desfaz a transação inteira sozinho. O
                // PDO não fica sabendo: o inTransaction() dele segue dizendo sim.
                if ($physical->transactions > 0 && (int) ($e->errorInfo[1] ?? 0) === 1213) {
                    $this->transactionUndoneByServer($physical);
                }
                throw $e;
            }
        });
    }

    private function insideSavepoint(Closure $callback): Closure
    {
        return function ($query, $bindings) use ($callback) {
            $pdo = $this->getPdo();
            $pdo->exec('SAVEPOINT mad_shared');
            try {
                $result = $callback($query, $bindings);
            } catch (Throwable $e) {
                try {
                    $pdo->exec('ROLLBACK TO SAVEPOINT mad_shared');
                } catch (Throwable) {
                    // conexão perdida: vale o erro da consulta
                }
                throw $e;
            }
            $pdo->exec('RELEASE SAVEPOINT mad_shared');

            return $result;
        };
    }

    /**
     * Comando que confirma a transação por conta própria (DDL no MySQL) ou que
     * não roda dentro de uma (CREATE DATABASE no Postgres). Antes, em outra
     * conexão, não tocava na transação de ninguém; segue assim.
     */
    private function keepForeignTransactionWhole(string $query): void
    {
        $physical = $this->physical;
        if ($physical->transactions === 0 || ! $physical->hasForeignFrame($this)) {
            return;
        }
        $pattern = $this->getDriverName() === 'pgsql'
            ? '/^\s*(?:(?:create|drop)\s+(?:database|tablespace)|vacuum|alter\s+system|(?:create|drop|reindex)\b.*\bconcurrently)\b/is'
            : '/^\s*(?:(?:create|drop)\s+(?!temporary)|alter|truncate|rename|lock\s+tables|unlock|analyze|optimize|repair|grant|revoke)\b/i';
        if (! preg_match($pattern, $query)) {
            return;
        }
        if (! $physical->participates($this)) {
            $this->leavePhysical($physical->connector);

            return;
        }
        if ($this->getDriverName() !== 'pgsql') {
            throw new \LogicException(
                "A conexão [{$this->getName()}] já gravou na transação que divide com outra (mad.shared_connections), e este comando a confirmaria pela metade. Rode-o antes ou depois da transação: "
                . mb_substr(trim($query), 0, 120)
            );
        }
    }

    // ─── Transações ───────────────────────────────────────────────────────

    /**
     * A transação de outra não conta: esta, como sem a chave, não está em
     * nenhuma. Conta como aberta a que outra desfez e esta ainda não encerrou.
     */
    public function transactionLevel()
    {
        if ($this->physical !== null && $this->ownFrames === [] && $this->physical->hasForeignFrame($this)) {
            return 0;
        }
        $own = $this->ownFrame();

        return $own?->cancelled ? max($this->transactions, $own->level) : $this->transactions;
    }

    public function transaction(Closure $callback, $attempts = 1)
    {
        $this->stayOutOfForeignTransaction();
        if ($this->physical === null) {
            return parent::transaction($callback, $attempts);
        }

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $this->beginTransaction();
            $frame = $this->ownFrame();
            // Dentro da transação de outro não dá para repetir só este pedaço.
            $canRetry = $frame?->level === 1 && $attempt < $attempts;

            try {
                $result = $callback($this);
            } catch (Throwable $e) {
                while ($frame !== null && in_array($frame, $this->ownFrames, true)) {
                    $this->rollBack();
                }
                if ($this->causedByConcurrencyError($e)) {
                    if ($canRetry) {
                        continue;
                    }
                    if ($frame !== null && $frame->level > 1) {
                        throw new DeadlockException($e->getMessage(), is_int($e->getCode()) ? $e->getCode() : 0, $e);
                    }
                }
                throw $e;
            }

            try {
                $this->commit();
            } catch (Throwable $e) {
                if ($frame === null || ! in_array($frame, $this->ownFrames, true)) {
                    throw $e; // já encerrada: o erro é de um afterCommit, ou outra a desfez
                }
                try {
                    $this->rollBack();
                } catch (Throwable) {
                    // vale o erro do commit
                }
                if ($canRetry && $this->causedByConcurrencyError($e)) {
                    continue;
                }
                throw $e;
            }

            return $result;
        }
    }

    protected function createTransaction()
    {
        $this->stayOutOfForeignTransaction();
        if ($this->physical === null) {
            parent::createTransaction();

            return;
        }
        $this->assertTransactionAlive();
        $this->internally(fn () => parent::createTransaction());

        $frame = new SharedFrame($this, $this->physical->transactions + 1);
        $this->physical->frames[] = $frame;
        $this->physical->enlist($this);
        $this->ownFrames[] = $frame;
    }

    public function commit()
    {
        $physical = $this->physical;
        if ($physical === null) {
            parent::commit();

            return;
        }

        $frame = $this->ownFrame();
        if ($frame?->cancelled) {
            array_pop($this->ownFrames);
            $this->fireConnectionEvent('rollingBack');

            throw SharedTransactionLostException::on($this->getName());
        }

        $others = [];
        if ($frame !== null) {
            if ($physical->top() !== $frame) {
                $frame->done = true;
                array_pop($this->ownFrames);
            } else {
                $others = $this->commitTop($physical);
                $others = [...$others, ...$this->settleDone($physical)];
            }
        }

        $this->fireConnectionEvent('committed');
        $this->announce($others, 'committed');
    }

    public function rollBack($toLevel = null)
    {
        $physical = $this->physical;
        if ($physical === null) {
            parent::rollBack($toLevel);

            return;
        }

        $own = $this->ownFrame();
        if ($own === null && $physical->hasForeignFrame($this)) {
            return; // a transação aberta é de outra: nesta não há nada a desfazer
        }
        if ($own?->cancelled) {
            // Já foi desfeita no servidor: falta só esta conexão saber.
            do {
                array_pop($this->ownFrames);
                $this->fireConnectionEvent('rollingBack');
                $own = $this->ownFrame();
            } while ($toLevel !== null && $own?->cancelled && $own->level > $toLevel);
            if ($toLevel === null) {
                return;
            }
        }

        $toLevel ??= ($own->level ?? $physical->transactions) - 1;
        if ($toLevel < 0 || $toLevel >= $physical->transactions) {
            return;
        }

        $others = $toLevel === 0 ? $physical->endTransaction($this) : [];
        try {
            $this->internally(fn () => parent::rollBack($toLevel));
        } catch (Throwable $e) {
            $this->dropFramesAbove($physical->transactions);
            throw $e;
        }
        $this->announce($others, 'rollingBack');
        $this->announce($this->settleDone($physical), 'committed');
    }

    protected function performRollBack($toLevel)
    {
        parent::performRollBack($toLevel);
        if ($this->physical !== null) {
            $this->dropFramesAbove((int) $toLevel);
        }
    }

    /**
     * Fecha o nível de cima; no primeiro, é o COMMIT de verdade.
     *
     * @return list<\Illuminate\Database\Connection> a quem avisar, se a transação acabou
     */
    private function commitTop(PhysicalConnection $physical): array
    {
        $level = $physical->transactions;
        if ($level === 1) {
            $this->fireConnectionEvent('committing');
            $this->internally(fn () => $this->getPdo()->commit());
        }

        $frame = array_pop($physical->frames);
        if ($this->ownFrame() === $frame) {
            array_pop($this->ownFrames);
        }
        $physical->transactions = $level - 1;
        $others = $level === 1 ? $physical->endTransaction($this) : [];

        $this->transactionsManager?->commit($this->getName(), $level, $level - 1);

        return $others;
    }

    /**
     * Níveis que o dono já confirmou e só esperavam o de cima fechar.
     *
     * @return list<\Illuminate\Database\Connection>
     */
    private function settleDone(PhysicalConnection $physical): array
    {
        $others = [];
        while ($physical->top()?->done) {
            $level = $physical->transactions;
            try {
                $others = [...$others, ...$this->commitTop($physical)];
            } catch (Throwable $e) {
                // O COMMIT falhou e o dono não está mais aqui para desfazer.
                if ($level === 1 && $physical->transactions === 1) {
                    $this->rollBack(0);
                }
                throw $e;
            }
        }

        return $others;
    }

    private function dropFramesAbove(int $level): void
    {
        $this->physical->truncate($level, $this);
        while (($own = $this->ownFrame()) !== null && ! $own->cancelled && $own->level > $level) {
            array_pop($this->ownFrames);
        }
    }

    private function transactionUndoneByServer(PhysicalConnection $physical): void
    {
        try {
            $this->getPdo()->rollBack(); // para o PDO também dar por encerrada
        } catch (Throwable) {
            // já encerrada
        }
        $others = $physical->endTransaction($this);
        $physical->truncate(0);
        $physical->transactions = 0;
        $this->transactionsManager?->rollback($this->getName(), 0);
        $this->announce($others, 'rollingBack');
    }

    private function ownFrame(): ?SharedFrame
    {
        return $this->ownFrames === [] ? null : $this->ownFrames[array_key_last($this->ownFrames)];
    }

    private function assertTransactionAlive(): void
    {
        if ($this->ownFrame()?->cancelled) {
            throw SharedTransactionLostException::on($this->getName());
        }
    }

    /**
     * As outras do grupo recebem o fim da transação no próprio nome: há quem
     * espere por ele para agir sobre o que gravou nessa conexão.
     *
     * @param list<\Illuminate\Database\Connection> $connections
     */
    private function announce(array $connections, string $event): void
    {
        foreach ($connections as $connection) {
            PhysicalConnection::announceTo($connection, static fn () => $connection->fireConnectionEvent($event));
        }
    }
}
