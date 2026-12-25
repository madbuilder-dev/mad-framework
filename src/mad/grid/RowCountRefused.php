<?php

namespace Mad\Grid;

/**
 * A contagem da linha expansível (fórum #659) desistiu: não dá para garantir
 * que o número bateria com a tela de dentro, ou a abertura dela tentou algo que
 * só pode acontecer quando a pessoa abre a linha de verdade. A listagem sai sem
 * números; nada disto chega ao navegador.
 *
 * @internal
 */
final class RowCountRefused extends \RuntimeException
{
    /**
     * @param string $rule    a regra, em palavras fixas: nunca SQL, valor nem id
     * @param bool   $lasting a tela sempre recusa até o código dela mudar
     */
    public function __construct(public readonly string $rule, public readonly bool $lasting = false)
    {
        parent::__construct('Linha expansível sem quantidade: ' . $rule);
    }
}
