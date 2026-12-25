<?php

namespace Mad\Form;

/**
 * Recusa do banco ao ler, trancar ou apagar as linhas de uma tabela sem coluna
 * de chave, sem o SQL: só com o código e o texto do banco. A exceção do Laravel
 * leva o SQL montado, aqui com todas as colunas da linha, inclusive as que a tela
 * não mostra: por isso ela também não vai como anterior. A disputa entre
 * gravações segue reconhecida.
 *
 * @internal ver MadFormKeylessRows
 */
final class KeylessRowsDbError extends \PDOException
{
    public function __construct(\Throwable $e)
    {
        while ($e->getPrevious() !== null) {
            $e = $e->getPrevious();   // a de trás é a do banco; as da frente levam o SQL
        }
        parent::__construct($e->getMessage());
        $this->code      = $e->getCode();
        $this->errorInfo = $e instanceof \PDOException ? $e->errorInfo : null;
    }
}
