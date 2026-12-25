<?php

namespace Mad\View;

/**
 * Menu de contexto da árvore (`<mad-tree-context-menu>`): um HTML só para
 * todos os nós, com os marcadores `{id}`, `{name}`, `{label}` e `{campo}`
 * trocados pelos dados de cada nó. O dado do nó vem do banco, então o escape
 * depende de onde o marcador está:
 *
 *  - texto e atributo comum: HTML;
 *  - atributo que o navegador, o Alpine ou o MadWire executa (`on*`, `@*`,
 *    `:*`, `x-*`, `mad-*`, `mad:*`, `data-mad-click`/`-change`/`-submit`,
 *    valor `javascript:`) e corpo de `<script>`: PhpLiteral::jsText();
 *  - corpo de `<style>`, `<xmp>`, `<iframe>`, `<noembed>`, `<noframes>` e
 *    `<noscript>` (texto cru para o navegador): também jsText;
 *  - fora de valor de atributo, dentro da tag: também jsText (sem espaço nem
 *    `=`, o valor não abre atributo novo);
 *  - endereço (`href`, `src`, `action`, `formaction`, `xlink:href`) com
 *    marcador: HTML, e o valor já preenchido que não for caminho, âncora,
 *    http, https, mailto ou tel vira um endereço inofensivo (`#`; no `src`,
 *    `about:blank`);
 *  - `srcdoc` com marcador: o valor é um documento HTML dentro do atributo;
 *    o marcador sai como texto nos dois níveis (`{html2:campo}`), e em
 *    posição de JS ou de endereço lá dentro, jsText.
 *
 * classify() lê o modelo com o leitor HTML5 do PHP (Dom\HTMLDocument, o mesmo
 * algoritmo do navegador) e o escreve de novo na forma canônica: todo valor de
 * atributo entre aspas duplas e sem aspa crua dentro, sem comentário. É nessa
 * forma que as tags e os atributos são achados com certeza (uma aspa solta, um
 * comentário ou um <style> com `<x a='` não deslocam mais nada). Sem o leitor,
 * ou com nome de tag ou de atributo que tem aspa, `<`, `=` ou crase, falha
 * fechado: todo marcador vira {js:campo}.
 *
 * Depois, marca uma vez por render os marcadores em posição de JS
 * (`{js:campo}`), põe `{:url2}`/`{:src2}` (aspas duplas) ou `{:url1}`/
 * `{:src1}` (aspas simples) no começo do valor de endereço que tem marcador
 * e aspas em valor de atributo sem aspas que tem marcador. fill() lê só o
 * modelo, numa passada: troca os campos e, no trecho de endereço marcado,
 * troca os campos dele e confere o endereço. Um valor já trocado nunca é
 * lido de novo como marcador. O modelo marcado também
 * vai para a página, e o madTreeView (mad-ui.js) faz a mesma troca e a mesma
 * conferência no nó incluído depois (treeAddNode).
 */
final class TreeMenuTemplate
{
    /** Elementos de texto cru (o navegador não lê tag dentro): o corpo vai como JS. */
    private const SCRIPT = '(<(script|style|xmp|iframe|noembed|noframes|noscript)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)(.*?)(<\/\2\s*>)';
    private const TAG    = '<[a-zA-Z](?:[^>"\']|"[^"]*"|\'[^\']*\')*>';
    private const ATTR   = '/([^\s"\'>\/=]+)(?:(\s*=\s*)("[^"]*"|\'[^\']*\'|[^\s"\'>]*))?/';
    private const FIELD  = '\{(js:|html2:)?(\w+)\}';
    /** Atributo que o navegador, o Alpine ou o MadWire executa. */
    private const JS_NAME = '/^(?:on|@|:|x-|mad-|mad:|data-mad-(?:click|change|submit)$)/i';
    /** Nome de tag ou de atributo que a forma canônica não escreve com certeza. */
    private const BAD_NAME = '/["\'<>=`\s\/]/';

    /** Atributo de endereço => valor inofensivo. */
    private const URL_ATTRS = ['href' => 'url', 'xlink:href' => 'url', 'action' => 'url', 'formaction' => 'url', 'src' => 'src'];

    public static function classify(string $tpl): string
    {
        $canon = self::canonical($tpl, false);

        return $canon === null ? self::failClosed($tpl) : self::classifyIn($canon, false);
    }

    /**
     * O HTML lido como o navegador lê e escrito de novo: valores de atributo
     * entre aspas duplas (aspa dupla e `&` dentro viram entidade), sem
     * comentário. $document: um documento inteiro (o do srcdoc); senão, um
     * pedaço do corpo. null = sem certeza (ver a classe).
     */
    private static function canonical(string $html, bool $document): ?string
    {
        if (!class_exists(\Dom\HTMLDocument::class)) {
            return null;
        }
        try {
            $doc = \Dom\HTMLDocument::createFromString(
                $document ? $html : '<!DOCTYPE html><html><head></head><body>' . $html . '</body></html>',
                LIBXML_NOERROR,
                'UTF-8'
            );
            foreach (iterator_to_array((new \Dom\XPath($doc))->query('//comment()')) as $c) {
                $c->remove();
            }
            foreach ($doc->getElementsByTagName('*') as $el) {
                if (preg_match(self::BAD_NAME, $el->localName) === 1) {
                    return null;
                }
                foreach ($el->attributes as $at) {
                    if (preg_match(self::BAD_NAME, $at->name) === 1) {
                        return null;
                    }
                }
            }

            return $document ? $doc->saveHtml() : (string) $doc->body?->innerHTML;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Sem certeza da estrutura: todo marcador sai como jsText, que não abre nada. */
    private static function failClosed(string $tpl): string
    {
        return self::js(self::disarm($tpl, '&#58;'));
    }

    /**
     * Uma passada só sobre o modelo marcado: o trecho de endereço (do marcador
     * até a aspa que fecha o atributo, no MODELO) tem os campos trocados e é
     * conferido; fora dele, cada campo é trocado. Nenhum valor preenchido é
     * lido de novo.
     *
     * @param array<string, string> $values
     */
    public static function fill(string $tpl, array $values): string
    {
        return (string) preg_replace_callback(
            '/\{:(url|src)2\}([^"]*)|\{:(url|src)1\}([^\']*)|' . self::FIELD . '/',
            static function (array $m) use ($values): string {
                if ($m[1] === null && $m[3] === null) {
                    return self::field((string) $m[5], (string) $m[6], $values);
                }
                $tipo  = $m[1] ?? $m[3];
                $link  = (string) ($m[2] ?? $m[4]);
                $fill  = static fn (string $part): string => self::fillFields($part, $values);
                $valor = \Mad\Ui\MadRecordLink::fillWhatsapp($link, static fn (string $k): ?string => $values[$k] ?? null, $fill)
                    ?? $fill($link);

                return self::safeUrl($valor) ? $valor : ($tipo === 'src' ? 'about:blank' : '#');
            },
            $tpl,
            -1,
            $count,
            PREG_UNMATCHED_AS_NULL
        );
    }

    /** @param array<string, string> $values */
    private static function fillFields(string $tpl, array $values): string
    {
        return (string) preg_replace_callback(
            '/' . self::FIELD . '/',
            static fn (array $m): string => self::field($m[1], $m[2], $values),
            $tpl
        );
    }

    /** @param array<string, string> $values */
    private static function field(string $kind, string $key, array $values): string
    {
        if (!array_key_exists($key, $values)) {
            return '{' . $key . '}';
        }
        $v = (string) $values[$key];
        if ($kind === 'js:') {
            return PhpLiteral::jsText($v);
        }
        $h = htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return $kind === 'html2:' ? htmlspecialchars($h, ENT_QUOTES, 'UTF-8') : $h;
    }

    /**
     * O endereço (valor de atributo, com entidades) é caminho, âncora, http,
     * https, mailto ou tel? Lê o valor como o navegador (entidades decodificadas)
     * e ignora espaço, tabulação, quebra de linha e caractere de controle em
     * qualquer lugar, e maiúsculas.
     */
    public static function safeUrl(string $attrValue): bool
    {
        $plain = (string) preg_replace_callback(
            '/&#(?:[xX]([0-9a-fA-F]+)|([0-9]+));?/',
            static function (array $m): string {
                $cp = ($m[1] ?? '') !== '' ? hexdec($m[1]) : (int) $m[2];
                $c  = ($cp > 0 && $cp <= 0x10FFFF) ? mb_chr((int) $cp, 'UTF-8') : false;

                return $c === false ? "\u{FFFD}" : $c;
            },
            $attrValue
        );
        $plain = html_entity_decode($plain, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $probe = strtolower((string) preg_replace('/[\x00-\x20\x7f]+/', '', $plain));

        return $probe === ''
            || preg_match('#^(?:[/?\#.\\\\]|https?:|mailto:|tel:)#', $probe) === 1
            || preg_match('#^[^/?\#\\\\]*:#', $probe) !== 1;
    }

    /**
     * O modelo pode trazer um texto igual a um marcador de endereço (texto
     * ecoado no Blade, por exemplo): ele é desarmado antes, e os únicos
     * marcadores de endereço do modelo marcado são os que classify() põe.
     */
    private static function classifyIn(string $tpl, bool $nested): string
    {
        return (string) preg_replace_callback(
            '/' . self::SCRIPT . '|' . self::TAG . '|[^<]+|</si',
            static function (array $m) use ($nested): string {
                if (($m[1] ?? '') !== '') {
                    return self::classifyTag(self::disarm($m[1], '&#58;'), $nested)
                        . self::js(self::disarm($m[3], '\u003a')) . $m[4];
                }
                if (preg_match('/^' . self::TAG . '$/s', $m[0]) === 1) {
                    return self::classifyTag(self::disarm($m[0], '&#58;'), $nested);
                }

                return self::disarm($m[0], '&#58;');
            },
            $tpl
        );
    }

    /** Troca os dois-pontos de um texto igual a marcador de endereço. */
    private static function disarm(string $s, string $colon): string
    {
        return (string) preg_replace('/\{:(?=(?:url|src)[12]\})/', '{' . $colon, $s);
    }

    /**
     * Valores de um nó: os campos simples do nó, com `id`, `name` e `label`
     * por cima (`name` e `label` são o texto mostrado no nó).
     *
     * @return array<string, string>
     */
    public static function nodeValues(array $node, string $label): array
    {
        $values = [];
        foreach ($node as $k => $v) {
            if (is_scalar($v)) {
                $values[(string) $k] = (string) $v;
            }
        }
        $values['id']    = (string) ($node['id'] ?? '');
        $values['name']  = $label;
        $values['label'] = $label;

        return \Mad\Ui\NavColumn::treeValues($values);
    }

    private static function classifyTag(string $tag, bool $nested): string
    {
        if (!preg_match('/^<[a-zA-Z][^\s\/>]*/', $tag, $nm)) {
            return $tag;
        }

        return self::js($nm[0]) . preg_replace_callback(
            self::ATTR,
            static function (array $a) use ($nested): string {
                $name = $a[1];
                if (!isset($a[2])) {
                    return self::js($name);
                }
                $val   = $a[3] ?? '';
                $quote = ($val !== '' && ($val[0] === '"' || $val[0] === "'")) ? $val[0] : '';
                $inner = $quote !== '' ? substr($val, 1, -1) : $val;
                if ($quote === '' && strpos($inner, '{') !== false) {
                    $quote = '"';
                }
                $lname     = strtolower($name);
                $hasMarker = preg_match('/\{\w+\}/', $inner) === 1;

                if (preg_match(self::JS_NAME, $name) || preg_match('/^\s*javascript:/i', $inner)) {
                    $inner = self::js($inner);
                } elseif ($hasMarker && $lname === 'srcdoc') {
                    $inner = $nested ? self::js($inner) : self::srcdoc($inner);
                } elseif ($hasMarker && isset(self::URL_ATTRS[$lname])) {
                    $inner = $nested
                        ? self::js($inner)
                        : '{:' . self::URL_ATTRS[$lname] . ($quote === "'" ? '1' : '2') . '}' . $inner;
                }

                return self::js($name) . $a[2] . $quote . $inner . $quote;
            },
            substr($tag, strlen($nm[0]))
        );
    }

    /**
     * Valor de `srcdoc` com marcador: um documento HTML dentro do atributo.
     * Lido como o navegador lê (entidades decodificadas, o documento pelo
     * leitor HTML5), classificado como modelo (posição de JS e de endereço
     * viram jsText) e com o resto dos marcadores como texto nos dois níveis;
     * volta codificado para o atributo.
     */
    private static function srcdoc(string $inner): string
    {
        $doc   = html_entity_decode($inner, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $canon = self::canonical($doc, true);
        $doc   = $canon === null ? self::failClosed($doc) : self::classifyIn($canon, true);
        $doc = (string) preg_replace('/\{(\w+)\}/', '{html2:$1}', $doc);

        return htmlspecialchars($doc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function js(string $s): string
    {
        return (string) preg_replace('/\{(\w+)\}/', '{js:$1}', $s);
    }
}
