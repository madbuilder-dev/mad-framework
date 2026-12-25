<?php

namespace Mad\Form;

/**
 * Tabela sem coluna de chave em que não dá para separar, no banco, as linhas que
 * a tela mostrou das que ela não mostrou. Desfaz a gravação da lista.
 *
 * @internal ver MadFormKeylessRows
 */
final class KeylessRowsUnclear extends \RuntimeException
{
}
