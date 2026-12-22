<?php

namespace Mad\View;

/**
 * Texto de atributo que os compiladores escrevem dentro de CÓDIGO: um escape
 * certo por contexto, num lugar só (fórum #629).
 *
 * Cada compilador tinha a sua cópia de `"'" . str_replace("'", "\\'", $v) . "'"`,
 * que escapa a aspa mas não a barra: `label="C:\"` saía `'C:\'` (a barra
 * escapava a aspa de fechamento e a tela inteira caía), e `\'` fechava a
 * string — o que vinha depois virava PHP. Aqui a barra e a aspa são tratadas
 * juntas, como faz o `var_export`.
 *
 * Contextos:
 *  - sq()       texto entre aspas simples do PHP;
 *  - dq()       texto entre aspas duplas do PHP (o cifrão também: sem ele,
 *               `{${f()}}` chama a função);
 *  - jsInAttr() texto JS entre aspas simples, dentro de um atributo HTML de
 *               aspas duplas (`onclick="Mad.go(<aqui>)"`);
 *  - jsText()   texto que entra em JS sem saber a posição (dentro ou fora
 *               de string), como o `{id}` do menu da árvore;
 *  - ident()   pedaço de nome de variável PHP;
 *  - bladeText() texto que vai para o template como HTML e não pode virar
 *               Blade (`{{ }}`, `@php`) nem tag.
 *
 * Valor sem barra, aspa, cifrão nem caractere especial sai igual ao que os
 * compiladores já escreviam: telas comuns compilam para o mesmo PHP.
 */
final class PhpLiteral
{
    /** `'texto'` — escapa `\` e `'`. Equivale ao var_export de uma string. */
    public static function sq(string $s): string
    {
        return "'" . strtr($s, ['\\' => '\\\\', "'" => "\\'"]) . "'";
    }

    /** `"texto"` — escapa `\`, `"` e `$` (nada é interpolado). */
    public static function dq(string $s): string
    {
        return '"' . strtr($s, ['\\' => '\\\\', '"' => '\\"', '$' => '\\$']) . '"';
    }

    /**
     * `'texto'` de JS dentro de um atributo HTML: primeiro o escape do JS
     * (barra, aspa, quebra de linha), depois o do HTML (o navegador decodifica
     * o atributo ANTES de entregar o código ao JS — por isso a ordem).
     */
    public static function jsInAttr(string $s): string
    {
        $js = strtr($s, [
            '\\'      => '\\\\',
            "'"       => "\\'",
            "\n"      => '\\n',
            "\r"      => '\\r',
            "\u{2028}" => '\\u2028',
            "\u{2029}" => '\\u2029',
        ]);

        return "'" . htmlspecialchars($js, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'";
    }

    /**
     * Texto que entra num trecho de JS sem saber se cai dentro de uma string
     * (`'…'`, `"…"`, `` `…` ``) ou solto no código (o `{id}` de
     * `params="{parent_id: {id}}"`). Número sai como está; letra, dígito e `_`
     * também; o resto vira `\uHHHH` (vale no JS e no JSON, que o MadWire lê no
     * `data-mad-click`). Dentro de qualquer string do JS o resultado é o texto
     * original; solto no código, o escape é erro de sintaxe e nada roda. Não tem aspa, `&`, `<` nem espaço: serve igual em atributo
     * HTML (qualquer aspa) e no corpo de um `<script>`, sem outro escape.
     */
    public static function jsText(string $s): string
    {
        if (preg_match('/^-?\d+(\.\d+)?$/D', $s)) {
            return $s;
        }

        $units = unpack('n*', mb_convert_encoding(mb_scrub($s, 'UTF-8'), 'UTF-16BE', 'UTF-8')) ?: [];
        $out = '';
        foreach ($units as $u) {
            if (($u >= 0x30 && $u <= 0x39) || ($u >= 0x41 && $u <= 0x5a) || ($u >= 0x61 && $u <= 0x7a) || $u === 0x5f) {
                $out .= chr($u);
            } else {
                $out .= sprintf('\\u%04x', $u);
            }
        }

        return $out;
    }

    /**
     * Pedaço de nome de variável: o que o PHP aceita num nome (letra, número,
     * `_` e bytes acima de 0x7f, o que cobre acento em UTF-8); o resto vira `_`.
     */
    public static function ident(string $s): string
    {
        return (string) preg_replace('/[^A-Za-z0-9_\x80-\xff]/', '_', $s);
    }

    /** É um nome de variável PHP válido (`itens`, `_x1`, `peças`)? Mesma regra do manual do PHP. */
    public static function isIdent(string $s): bool
    {
        return preg_match('/^[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*$/', $s) === 1;
    }

    /**
     * Texto que vai para o template como HTML: escapado para o navegador e
     * sem `{` nem `@`, para o Blade não ler `{{ }}`, `{!! !!}` ou `@php` ali.
     */
    public static function bladeText(string $s): string
    {
        return strtr(htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), [
            '@' => '&#64;',
            '{' => '&#123;',
        ]);
    }
}
