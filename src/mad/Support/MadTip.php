<?php

namespace Mad\Support;

/**
 * Dica (o balão do `title`) com formatação escrita na tela.
 *
 * A dica é texto puro. A formatação simples que o desenvolvedor escreve na
 * própria tag — `<b>`, `<i>`, `<br>`, lista — vale, e o dado misturado nela
 * (`title="Cliente: <b>{{ $nome }}</b>"`, `popover-content="<b>{nome}</b>"`)
 * entra como texto. Quem separa os dois é a compilação da tela, que ainda
 * conhece o que foi escrito e o que é dado; o resultado sai no atributo
 * `data-mad-tip-html`, e o `title` ao lado fica com o texto sem as tags (nome
 * acessível). Sem esse atributo o mad-ui.js mostra o `title` como texto.
 *
 * Dica que chega pronta — numa variável, numa string já montada, posta pelo
 * JavaScript — não tem como ser separada: é texto.
 *
 * @internal usado pelos compiladores e pelos templates do framework
 */
final class MadTip
{
    /** Atributo que leva a dica formatada. */
    public const ATTR = 'data-mad-tip-html';

    /** O que a dica aceita, sempre sem atributo. */
    private const KEEP = ['b' => 'b', 'strong' => 'strong', 'i' => 'i', 'em' => 'em', 'br' => 'br', 'ul' => 'ul', 'ol' => 'ol', 'li' => 'li'];

    /** Outra tag de bloco: some, e no lugar fica a quebra de linha que ela fazia. */
    private const BLOCK = ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'tr', 'table', 'section', 'article', 'header', 'footer', 'blockquote', 'pre', 'dl', 'dt', 'dd', 'hr'];

    /** Outra tag de texto: some, e o que está dentro fica. */
    private const INLINE = ['span', 'a', 'u', 's', 'small', 'big', 'font', 'center', 'code', 'kbd', 'mark', 'sub', 'sup', 'del', 'ins', 'label', 'abbr', 'cite', 'q', 'img', 'svg', 'input', 'button', 'thead', 'tbody', 'tfoot', 'td', 'th', 'wbr', 'nobr'];

    /** Somem com o conteúdo. */
    private const DROP = 'script|style|template|iframe|object|noscript|textarea|select|title';

    private const TAG_RE = '#</?([a-zA-Z][a-zA-Z0-9]*)(?=[\s/>])(?:[^<>"\']|"[^"]*"|\'[^\']*\')*>#';

    /** O texto escrito na tela tem tag de HTML? (`<nome>` e `a < b` não são.) */
    public static function hasTag(string $literal): bool
    {
        if (!str_contains($literal, '<') || !preg_match_all(self::TAG_RE, $literal, $m)) {
            return false;
        }
        foreach ($m[1] as $tag) {
            if (self::known(strtolower($tag))) {
                return true;
            }
        }

        return false;
    }

    private static function known(string $tag): bool
    {
        return isset(self::KEEP[$tag]) || in_array($tag, self::BLOCK, true) || in_array($tag, self::INLINE, true)
            || in_array($tag, explode('|', self::DROP), true);
    }

    /**
     * HTML da dica a partir do que foi escrito na tela. Do que sai daqui, `<`
     * só existe nas tags de KEEP, sem atributo.
     */
    public static function clean(string $literal): string
    {
        $literal = (string) preg_replace('#<(' . self::DROP . ')(?=[\s/>])[\s\S]*?</\1\s*>|<!--[\s\S]*?-->#i', '', $literal);
        $out = '';
        $pos = 0;
        preg_match_all(self::TAG_RE, $literal, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($tags as $t) {
            [$raw, $at] = $t[0];
            $tag = strtolower($t[1][0]);
            if (!self::known($tag)) {
                continue;   // `<nome>`: é texto, entra no próximo trecho
            }
            $out .= self::plainText(substr($literal, $pos, $at - $pos));
            $pos  = $at + strlen($raw);
            $end  = $raw[1] === '/';
            if ($tag === 'br') {
                $out .= '<br>';   // `</br>` também quebra a linha no navegador
            } elseif (isset(self::KEEP[$tag])) {
                $out .= ($end ? '</' : '<') . $tag . '>';
            } elseif (in_array($tag, self::BLOCK, true)) {
                $out .= "\x02";
            }
        }
        $out .= self::plainText(substr($literal, $pos));

        // Blocos: uma quebra entre eles, nenhuma nas pontas nem ao lado de outra.
        $out = (string) preg_replace('/^[\s\x02]*\x02\s*|\s*\x02[\s\x02]*$/', '', $out);
        $out = (string) preg_replace('/(<br>|<\/?[uo]l>|<\/?li>)\s*\x02[\s\x02]*|\s*\x02[\s\x02]*(?=<br>|<\/?[uo]l>|<\/?li>)/', '$1', $out);

        return (string) preg_replace('/\s*\x02[\s\x02]*/', '<br>', $out);
    }

    /** Trecho escrito na tela: a entidade continua valendo, `<` e `>` são texto. */
    private static function plainText(string $s): string
    {
        return strtr($s, ['<' => '&lt;', '>' => '&gt;', '"' => '&quot;', "\x02" => '']);
    }

    /** O HTML da dica como texto corrido (nome acessível, dica sem o mad-ui.js). */
    public static function plain(string $html): string
    {
        $text = (string) preg_replace('/<br>|<\/li>|<\/?[uo]l>/', "\n", $html);
        $text = html_entity_decode((string) preg_replace('/<\/?[a-z]+>/', '', $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[ \t]*\n\s*/', "\n", $text));
    }

    /** Um dado dentro da dica: sempre texto. */
    public static function data(mixed $value): string
    {
        return htmlspecialchars(is_scalar($value) || $value instanceof \Stringable ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * O dado de um `{{ }}` (ou `{!! !!}`) do atributo, como o navegador o lê
     * depois de decodificar o atributo — o mesmo texto que o `title` mostra.
     */
    public static function echoed(mixed $value, bool $raw = false): string
    {
        $attr = $raw || $value instanceof \Illuminate\Contracts\Support\Htmlable
            ? ($value instanceof \Illuminate\Contracts\Support\Htmlable ? $value->toHtml() : self::str($value))
            : e($value);

        return self::data(html_entity_decode($attr, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }

    /**
     * Máscara com campo (`<b>{cliente->nome}</b><br>{obs}`): o que está escrito
     * é formatação, o que `$resolve` devolve é dado. Vazio quando a máscara não
     * tem tag (a dica é o texto de sempre).
     *
     * @param callable(string): string $resolve recebe o token inteiro (`{campo}`)
     */
    public static function fromMask(string $mask, callable $resolve): string
    {
        if (!self::hasTag($mask)) {
            return '';
        }
        [$html, $tokens] = self::split($mask, '/\{[^}]+\}/');

        return strtr(self::clean($html), array_map(static fn (string $t): string => self::data($resolve($t)), $tokens));
    }

    /**
     * Troca cada pedaço que casa com `$re` por uma marca que passa intacta por
     * {@see clean()}.
     *
     * @return array{0: string, 1: array<string, string>} [texto com marcas, marca => pedaço]
     */
    private static function split(string $text, string $re): array
    {
        $text   = str_replace(["\x02", "\x03"], '', $text);
        $tokens = [];
        $text   = (string) preg_replace_callback($re, static function (array $m) use (&$tokens): string {
            $mark = "\x03" . count($tokens) . "\x03";
            $tokens[$mark] = $m[0];

            return $mark;
        }, $text);

        return [$text, $tokens];
    }

    /** `{{ }}`, `{!! !!}`, comentário e diretiva do Blade dentro de um atributo. */
    private const BLADE_RE = '/\{\{--[\s\S]*?--\}\}|\{!![\s\S]*?!!\}|\{\{[\s\S]*?\}\}|\B@[a-zA-Z]+(?:\s*(\((?:[^()]|(?1))*\)))?/';

    /**
     * Valor literal de um atributo de dica (`title="…"`) separado em formatação
     * e dado. null: sem tag, ou com algo que não dá para separar.
     *
     * @return array{0: string, 1: string}|null [expressão PHP do HTML da dica, valor do `title` sem as tags, em Blade]
     */
    public static function compile(string $value): ?array
    {
        if (!str_contains($value, '<') && !str_contains($value, '&lt;')) {
            return null;
        }
        [$text, $tokens] = self::split($value, self::BLADE_RE);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (!self::hasTag($text)) {
            return null;
        }
        $html  = self::clean($text);
        $expr  = [];
        $plain = htmlspecialchars(self::plain($html), ENT_QUOTES, 'UTF-8');
        foreach (preg_split('/(\x03\d+\x03)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            $code = $tokens[$part] ?? null;
            if ($code === null) {
                $expr[] = \Mad\View\PhpLiteral::sq($part);
            } elseif (str_starts_with($code, '{{--')) {
                continue;
            } elseif (str_starts_with($code, '{!!')) {
                $expr[] = '\\Mad\\Support\\MadTip::echoed(' . trim(substr($code, 3, -3)) . ', true)';
            } elseif (str_starts_with($code, '{{')) {
                $expr[] = '\\Mad\\Support\\MadTip::echoed(' . trim(substr($code, 2, -2)) . ')';
            } else {
                return null;   // diretiva no meio da dica: fica texto
            }
        }

        return [implode(' . ', $expr) ?: "''", strtr($plain, $tokens)];
    }

    /** ` data-mad-tip-html="…"` para pôr ao lado do `title`, ou vazio. */
    public static function attr(mixed $html): string
    {
        $html = self::str($html);

        return $html === '' ? '' : ' ' . self::ATTR . '="' . htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
    }

    /**
     * `title="…"` das tags comuns da tela. Roda com os componentes já
     * compilados; PHP, script, estilo e comentário ficam como estão.
     */
    public static function compileTags(string $blade): string
    {
        if (!preg_match('#\s(?:title|data-mad-title)\s*=\s*["\'][^"\']*(?:<|&lt;)#i', $blade)) {
            return $blade;
        }
        $keep = '#<\?(?:php|=)[\s\S]*?(?:\?>|\z)|@php\b[\s\S]*?@endphp\b|@verbatim\b[\s\S]*?@endverbatim\b|\{\{--[\s\S]*?--\}\}'
            . '|<script\b[\s\S]*?</script\s*>|<style\b[\s\S]*?</style\s*>|<(?:pre|code)\b[\s\S]*?</(?:pre|code)\s*>#i';
        [$text, $blocks] = self::split($blade, $keep);
        $text = (string) preg_replace_callback(
            '#(\s)(title|data-mad-title)(\s*=\s*)(?|"([^"]*)"|\'([^\']*)\')#i',
            static function (array $m): string {
                $tip = str_contains($m[4], "\x03") ? null : self::compile($m[4]);
                if ($tip === null) {
                    return $m[0];
                }
                // Aspas do `{{ }}` do autor: as do atributo continuam sendo as dele.
                $q = $m[0][strlen($m[0]) - 1];

                return $m[1] . $m[2] . $m[3] . $q . $tip[1] . $q . '<?php echo \\Mad\\Support\\MadTip::attr(' . $tip[0] . '); ?>';
            },
            $text
        );

        return strtr($text, $blocks);
    }
}
