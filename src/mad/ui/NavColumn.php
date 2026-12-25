<?php

namespace Mad\Ui;

/**
 * A coluna no destino de um botão: `navigate="Tela::metodo({coluna})"`.
 *
 * Um lugar só diz qual nome vale entre as chaves e troca o marcador pelo valor
 * do registro. Quem usa: a ação da listagem (GridAction), o botão do cadastro
 * (MadBlade), as ações do quadro (MadKanban), o clique do mapa (MadMap), o menu
 * da árvore (MadGridCompiler + TreeMenuTemplate) e a ação da Lista de itens
 * (`_runAction` no mad-ui.js, com a mesma regra).
 *
 * Nome aceito: letra (com ou sem acento), número, `_`, espaço e hífen, sem
 * espaço nem hífen na ponta. O nome é DADO: só serve de chave para buscar o
 * valor no registro. Texto entre chaves fora dessa forma não é coluna.
 */
final class NavColumn
{
    /** O nome, sem as chaves (usar com o modificador `u`). */
    private const NAME = '[\p{L}\p{M}\p{N}_](?:[\p{L}\p{M}\p{N}_ \-]*[\p{L}\p{M}\p{N}_])?';

    private const TREE_PREFIX = '_navcol_';

    /** `$name` é um nome de coluna aceito? */
    public static function isName(string $name): bool
    {
        return preg_match('/^' . self::NAME . '$/uD', $name) === 1;
    }

    /** O nome em `{coluna}` (o argumento inteiro), ou null se não for uma coluna. */
    public static function name(string $arg): ?string
    {
        $arg = trim($arg);
        if (strlen($arg) < 3 || $arg[0] !== '{' || !str_ends_with($arg, '}')) {
            return null;
        }
        $name = trim(substr($arg, 1, -1), ' ');

        return self::isName($name) ? $name : null;
    }

    /**
     * Troca cada `{coluna}` de `$text` pelo valor da linha.
     *
     * Coluna que a linha não tem: `{id}` vale `$id`; as outras, vazio. Um texto
     * fixo com chaves no meio (`ver {pasta do cliente}`) não é coluna e fica
     * como foi escrito.
     *
     * @param array<string, mixed> $row
     */
    public static function fill(string $text, array $row, mixed $id): string
    {
        $value = static function (array $m) use ($text, $row, $id): string {
            if (array_key_exists($m[1], $row)) {
                return (string) $row[$m[1]];
            }
            if ($m[1] === 'id') {
                return (string) $id;
            }

            return $m[0] === $text || preg_match('/^\w+$/D', $m[1]) === 1 ? '' : $m[0];
        };

        // null: o texto não é UTF-8 e só o nome simples pode ser lido.
        return preg_replace_callback('/\{(' . self::NAME . ')\}/u', $value, $text)
            ?? (string) preg_replace_callback('/\{(\w+)\}/', $value, $text);
    }

    /**
     * O texto como string PHP no código que os compiladores escrevem.
     *
     * Texto comum sai entre aspas simples, como sempre. Fora disso, tudo o que
     * não é letra nem número vai como `\xHH`: o Blade ainda lê o código gerado
     * como texto (`@php`, comentário, tag de componente) e não pode achar nada
     * dentro de um argumento.
     */
    public static function phpText(string $text): string
    {
        if (preg_match('/^[\p{L}\p{M}\p{N}_ .,:;\/\-{}\'"]*$/uD', $text) === 1 && !str_contains($text, '{{')) {
            return \Mad\View\PhpLiteral::sq($text);
        }

        return '"' . preg_replace_callback(
            '/[^A-Za-z0-9]/',
            static fn (array $m): string => sprintf('\x%02X', ord($m[0])),
            $text
        ) . '"';
    }

    /**
     * Devolve à URL assada no servidor o marcador `__MAD_<chave>__` como o
     * navegador o procura: a montagem da URL codifica o espaço e o acento da
     * chave, e a troca no clique não o achava.
     *
     * @param list<int|string> $keys
     */
    public static function urlTemplate(string $url, array $keys): string
    {
        foreach ($keys as $key) {
            $mark = '__MAD_' . $key . '__';
            $url  = str_replace([urlencode($mark), rawurlencode($mark)], $mark, $url);
        }

        return $url;
    }

    /**
     * O marcador da coluna no menu da árvore. O modelo do menu é HTML e JS ao
     * mesmo tempo e só lê marcador simples (`{campo}`): o nome livre vai
     * codificado, e o valor chega por {@see treeValues()}.
     */
    public static function treeMark(string $name): string
    {
        return preg_match('/^\w+$/D', $name) === 1 ? '{' . $name . '}' : '{' . self::TREE_PREFIX . bin2hex($name) . '}';
    }

    /**
     * Os valores do nó, com a chave codificada das colunas de nome livre junto.
     *
     * @param  array<string, string> $values
     * @return array<string, string>
     */
    public static function treeValues(array $values): array
    {
        foreach ($values as $name => $value) {
            $mark = substr(self::treeMark((string) $name), 1, -1);
            if ($mark !== (string) $name) {
                $values[$mark] = $value;
            }
        }

        return $values;
    }
}
