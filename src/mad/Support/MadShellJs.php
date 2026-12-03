<?php

namespace Mad\Support;

/**
 * Marcador: o `mad.js` deste pacote tem o `window.MadShell` v1 (API da casca
 * por regiões: gaveta, painel das ações, tela ativa, eventos, item ativo,
 * contador, navegação) e o `mad-ui.css` tem as regras de `data-mad-regions`,
 * `data-mad-mobile-header` e `--mad-shell-bottom-inset`.
 *
 * O esqueleto só desenha região de tema com `VERSION >= 1`: esqueleto novo
 * sobre pacote velho fica com a casca padrão inteira (e avisa o
 * administrador para atualizar o Mad Framework).
 */
final class MadShellJs
{
    public const VERSION = 1;
}
