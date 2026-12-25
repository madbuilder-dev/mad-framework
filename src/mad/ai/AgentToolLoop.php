<?php

namespace Mad\Ai;

use Laravel\Ai\Exceptions\ToolExecutionException;
use Laravel\Ai\Gateway\TextGenerationLoop;
use Mad\Database\OpenTransactions;
use Mad\Database\UnclosedTransactionException;
use Mad\Log\ToolErrorLog;

/**
 * O laço de ferramentas do laravel/ai com um cuidado a mais: a conversa segue
 * depois que uma ferramenta falha, então a transação que ela deixou aberta é
 * desfeita antes da ferramenta seguinte ({@see OpenTransactions}). Se não der
 * para desfazer, a conversa para e o erro sobe para quem chamou.
 *
 * O resultado da ferramenta que não terminou é uma frase fixa, e o erro completo
 * vai para o registro do aplicativo, uma vez só ({@see ToolFailure}); na chamada
 * aprovada, que o pacote não registra, vai sem os valores. Mensagem
 * escrita para a pessoa continua passando: validação (o pacote já a devolve como
 * texto), regra de negócio e recusa de permissão ou de escopo.
 *
 * Instalado por {@see \Mad\MadServiceProvider::bootAiToolLoop()} no provedor de
 * cada execução, com o agente do framework ou com um agente do aplicativo.
 */
final class AgentToolLoop extends TextGenerationLoop
{
    private ?UnclosedTransactionException $halted = null;

    private bool $approving = false;

    /** Assinatura aberta: o pacote já acrescentou parâmetros aqui. */
    protected function executeTool(mixed ...$args): string
    {
        if ($this->halted !== null) {
            throw $this->halted;
        }

        $open = OpenTransactions::mark();
        try {
            return parent::executeTool(...$args);
        } catch (ToolExecutionException $e) {
            throw $this->settle($e, $open);
        }
    }

    /** Subagente com resposta aos poucos: não passa por executeTool(). */
    protected function executeAgentToolStreaming(mixed ...$args): \Generator
    {
        $open = OpenTransactions::mark();
        try {
            return yield from parent::executeAgentToolStreaming(...$args);
        } catch (ToolExecutionException $e) {
            throw $this->settle($e, $open);
        }
    }

    /** Aqui o pacote segura qualquer exceção da ferramenta aprovada, até a que manda parar. */
    protected function resolveApprovalResults(mixed ...$args): array
    {
        $this->approving = true;
        try {
            $results = parent::resolveApprovalResults(...$args);
        } finally {
            $this->approving = false;
        }

        return $this->halted !== null ? throw $this->halted : $results;
    }

    private function settle(ToolExecutionException $e, OpenTransactions $open): \Throwable
    {
        try {
            if ($e->exception instanceof UnclosedTransactionException) {
                throw $e->exception;
            }
            $open->undo($e->exception);
        } catch (UnclosedTransactionException $left) {
            return $this->halted = $left;
        }

        return $this->neutral($e);
    }

    /** O pacote devolve ao modelo, ao navegador e à conversa guardada o texto desta exceção. */
    private function neutral(ToolExecutionException $e): ToolExecutionException
    {
        $cause = $e->exception;

        if ($cause instanceof ToolFailure || ToolFailure::isForPeople($cause)) {
            return $e;
        }
        if ($this->approving) {
            ToolErrorLog::write($cause); // o pacote não registra este caminho: linha nova, sem valores
        }

        return new ToolExecutionException(new ToolFailure(ToolFailure::text($cause, logged: $this->approving)));
    }
}
