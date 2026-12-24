<?php

namespace Mad\Support;

/**
 * CssUnits — ponto ÚNICO de normalização de valor autorado que vira CSS inline.
 *
 * ## Por que isto existe
 *
 * Todo componente MAD aceita largura/altura/gap como atributo, e o contrato
 * DOCUMENTADO é "número = px" (`width="140"`). Só que `140` não é `<length>` em
 * CSS — é número puro, e o browser trata a declaração como inválida. Antes deste
 * arquivo havia CINCO dialetos para resolver isso, e três formas de falhar:
 *
 *   FATAL      — o valor cai num `grid-template-columns`. Um track inválido
 *                invalida a declaração INTEIRA: o browser descarta o template
 *                todo, o `display:grid` cai numa coluna implícita e o componente
 *                inteiro empilha. Uma coluna mal escrita derrubava a tela.
 *                (era o caso do <mad-field-list> e do <mad-form-grid template>)
 *   SILENCIOSA — o valor cai num `width:`/`height:` solto. Só aquela declaração
 *                morre; o elemento fica no tamanho automático e a prop
 *                simplesmente não faz nada. Sem erro, sem log — o autor conclui
 *                que "o atributo não funciona".
 *   UNIDADE
 *   DUPLA      — o blade concatenava `px` sem checar (`height:{{ $h }}px`), então
 *                quem escrevia `height="300px"` gerava `300pxpx` e caía na
 *                silenciosa pelo caminho oposto.
 *
 * ## Por que três funções, e não uma
 *
 * O fallback correto depende de ONDE o valor vai:
 *   - num track de grid, devolver '' mataria a declaração inteira → `1fr`;
 *   - num `width:` solto, `1fr` é absurdo → devolve '' e o CALLER OMITE a
 *     declaração (não emitir nada é melhor que emitir algo que o browser ignora).
 * Era exatamente essa distinção que os cinco dialetos anteriores não expressavam.
 *
 * ## Efeito colateral de segurança
 *
 * Vários call sites concatenavam o valor autorado no atributo `style` SEM
 * escapar. A allow-list aqui é a mitigação: qualquer coisa com aspas, `;`, `<`
 * ou `>` não casa nenhum padrão e cai no fallback, então não existe mais caminho
 * de um atributo autorado fechar o `style="` e injetar markup.
 */
final class CssUnits
{
    /** Comprimento com unidade. `fr` só é válido em track — ver $trackUnits. */
    private const LENGTH_UNITS = 'px|%|em|rem|ch|ex|vw|vh|vmin|vmax|pt|pc|in|cm|mm|q';

    /** Palavras-chave de dimensionamento intrínseco. */
    private const KEYWORDS = 'auto|min-content|max-content|fit-content|inherit|initial|unset|revert';

    /**
     * Funções aceitas. O charset interno é restrito de propósito: sem aspas,
     * sem `;`, sem `<`/`>` — é o que impede fuga do atributo style.
     */
    private const FN_RE = '/^(minmax|calc|clamp|min|max|fit-content|repeat|var)\(\s*[a-z0-9\s.,%+*\/()_-]*\)$/i';

    /**
     * Comprimento solto: `width:`, `height:`, `gap:`, `max-width:`, custom
     * property de dimensão.
     *
     * `'140'` → `'140px'`; `'30%'`/`'2rem'`/`'auto'`/`'calc(100% - 8px)'` passam;
     * irreconhecível → $fallback (padrão `''`, que o caller usa como sinal para
     * NÃO emitir a declaração).
     */
    public static function length(string $v, string $fallback = ''): string
    {
        $v = trim($v);

        if ($v === '') {
            return $fallback;
        }

        // Contrato documentado: número puro = px.
        if (is_numeric($v)) {
            return $v . 'px';
        }

        if (preg_match('/^\d*\.?\d+(' . self::LENGTH_UNITS . ')$/i', $v)) {
            return $v;
        }

        if (preg_match('/^(' . self::KEYWORDS . ')$/i', $v)) {
            return $v;
        }

        if (preg_match(self::FN_RE, $v)) {
            return $v;
        }

        return $fallback;
    }

    /**
     * Medida em px que só aceita INTEIRO e tem faixa: `'300'` → `'300px'`.
     *
     * Mais estrita que `length()`: sem unidade, sem função, sem palavra-chave.
     * Inteiro positivo fora da faixa vai para o limite mais próximo. Vazio, zero,
     * negativo, decimal, flag nua ou qualquer outro texto devolve '' — o caller
     * omite a declaração.
     */
    public static function intPx(mixed $v, int $min, int $max): string
    {
        $v = is_int($v) || is_string($v) ? trim((string) $v) : '';
        if (!preg_match('/^[0-9]+\z/', $v) || (int) $v === 0) {
            return '';
        }

        return max($min, min($max, (int) $v)) . 'px';
    }

    /** Ligado só durante fullPercent(): percentual em width/max-width do campo vale 100%. */
    private static bool $fullPercent = false;

    /**
     * Roda `$render` com a largura em percentual dos campos valendo 100%.
     *
     * `width="35%"` é a parte do campo no PAINEL de filtros. No balão de um
     * filtro só (Barra e Chips), o mesmo 35% contava sobre o balão e o campo
     * abria com uns 90px (fórum #476). Px, campo sem largura e min()/max()/
     * clamp() (que já trazem o seu limite) saem como sempre. Só o que aparece
     * muda: o valor escrito na tela é o mesmo.
     *
     * @template T
     * @param callable():T $render
     * @return T
     */
    public static function fullPercent(callable $render): mixed
    {
        $before = self::$fullPercent;
        self::$fullPercent = true;
        try {
            return $render();
        } finally {
            self::$fullPercent = $before;
        }
    }

    /** Comprimento do wrapper do campo, já com a regra do fullPercent(). */
    private static function fieldLength(mixed $v): string
    {
        $len = is_scalar($v) ? self::length((string) $v) : '';

        return self::$fullPercent && preg_match('/^(?:[\d.]+%|calc\(.*%.*\))$/i', $len) ? '100%' : $len;
    }

    /**
     * Fragmento `style` do wrapper `.mad-field`: `width:` + `max-width:` +
     * `--mad-label-gap`.
     *
     * Substitui a linha que estava DUPLICADA em 47 componentes de campo
     * (`$_dimStyle = ($width !== '' ? 'width:'.e($width).';' : '') . …`). Nenhum
     * deles normalizava, então `<mad-input-field width="200">` emitia
     * `style="width:200"` — declaração inválida, descartada, e a prop
     * simplesmente não fazia nada. Falha SILENCIOSA em 47 lugares ao mesmo tempo,
     * cada um com sua própria cópia da mesma linha.
     *
     * Declaração só é emitida quando o valor normaliza: melhor não emitir nada
     * que emitir algo que o browser ignora. Aceita mixed porque os props chegam
     * como int, string ou null dependendo de quem escreveu o blade.
     *
     * O 3º argumento (`$labelGap`) é a distância label→campo do PRÓPRIO campo e
     * sai como custom property `--mad-label-gap`, não como `gap:` direto — ver o
     * comentário no corpo.
     */
    public static function dim(mixed $width, mixed $maxWidth = null, mixed $labelGap = null): string
    {
        $out = '';

        $w = self::fieldLength($width);
        if ($w !== '') {
            $out .= 'width:' . $w . ';';
        }

        $mw = self::fieldLength($maxWidth);
        if ($mw !== '') {
            $out .= 'max-width:' . $mw . ';';
        }

        // --mad-label-gap: distância label→campo (e campo→dica) do PRÓPRIO campo.
        // Custom property, e não `gap:` direto, porque o wrapper é o mesmo elemento
        // que carrega width/max-width: um `gap` inline venceria o tema E o <mad-form>
        // sem jeito de "voltar ao padrão". Como var, a cascata resolve sozinha:
        // :root (tema) < <form style> < este wrapper.
        $lg = is_scalar($labelGap) ? self::length((string) $labelGap) : '';
        if ($lg !== '') {
            $out .= '--mad-label-gap:' . $lg . ';';
        }

        return $out;
    }

    /**
     * Cor autorada que vai para um atributo `style`.
     *
     * Aceita hex, as funções de cor (`rgb()`, `hsl()`, `hwb()`, `lab()`, `lch()`,
     * `oklab()`, `oklch()`), `var(--token)` com ou sem cor reserva, ou nome CSS
     * (`red`, `transparent`). Qualquer outra coisa — `;`, aspas, `url(`,
     * `expression(`, `<` — devolve `''`, e o caller OMITE a declaração. Mesma
     * allow-list do `color` do `<mad-btn>`.
     */
    public static function color(mixed $v): string
    {
        if (!is_scalar($v)) {
            return '';
        }

        $v = trim((string) $v);
        if ($v === '') {
            return '';
        }

        $cor = '#[0-9a-f]{3,8}|(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch)\([\w\s.,%\/+-]+\)|[a-z]+';

        return preg_match('/^(?:' . $cor . '|var\(--[\w-]+(?:\s*,\s*(?:' . $cor . '))?\s*\))$/iD', $v) ? $v : '';
    }

    /**
     * Estilo do LABEL do campo: `label-color`, `label-size`, `label-weight`,
     * `label-italic`.
     *
     * Sai como custom properties (`--mad-label-*`) no wrapper `.mad-field`, e o
     * `.mad-label` do mad-ui.css lê cada uma com o valor padrão do framework como
     * fallback. Custom property, e não `color:` direto no label, pelo mesmo motivo
     * do `--mad-label-gap`: a cascata resolve sozinha — `<mad-form label-*>`
     * (style no `<form>`) vale para a tela toda, e o campo que define a sua
     * continua mandando, porque o wrapper dele é o ancestral mais próximo.
     */
    public static function labelStyle(mixed $color, mixed $size = null, mixed $weight = null, mixed $italic = null): string
    {
        return self::textVars('label', $color, $size, $weight, $italic);
    }

    /**
     * Destaque do CONTROLE do campo (o input/select/textarea): `input-bg`,
     * `input-color`, `input-weight`, `input-italic` e a borda
     * (`input-border-color`, `input-border-width`, `input-border-sides`, ver
     * inputBorder()).
     *
     * Mesmo mecanismo do labelStyle(): `--mad-input-*` no wrapper, lidas pelas
     * regras de `.mad-input`, `.mad-textarea`, `.mad-sel-control` etc. O select
     * vira `.mad-sel` no JS, então estilo inline no `<select>` nativo se perderia;
     * a var no wrapper sobrevive à troca.
     *
     * Fundo sem cor do texto: a tinta do tema troca no escuro (fica clara) e o
     * fundo escolhido não — um amarelo claro com texto quase branco some. Com
     * fundo hex opaco e sem `input-color`, a tinta vira a de maior contraste com
     * aquele fundo (a escura ou a clara do tema padrão), igual nos dois temas.
     */
    public static function inputStyle(
        mixed $bg,
        mixed $color = null,
        mixed $weight = null,
        mixed $italic = null,
        mixed $borderColor = null,
        mixed $borderWidth = null,
        mixed $borderSides = null,
    ): string {
        $out = '';

        $b = self::color($bg);
        if ($b !== '') {
            $out .= '--mad-input-bg:' . $b . ';';
        }

        if (self::color($color) === '' && $b !== '') {
            $color = self::contrastInk($b);
        }

        return $out . self::textVars('input', $color, null, $weight, $italic)
            . self::inputBorder($borderColor, $borderWidth, $borderSides);
    }

    /** Lados da borda do campo e o sufixo da var de cada um. */
    private const BORDER_SIDES = ['top' => 't', 'right' => 'r', 'bottom' => 'b', 'left' => 'l'];

    /** Espessura máxima da borda do campo (px): cabe no padding do combo (5px) sem mudar a altura. */
    public const INPUT_BORDER_MAX = 6;

    /**
     * Borda do controle do campo (fórum #315): `input-border-color`,
     * `input-border-width` (px, 1 a INPUT_BORDER_MAX) e `input-border-sides`
     * (`top,bottom`…; vazio ou `all` = os quatro lados).
     *
     * Sai por lado (`--mad-input-bw-t`, `--mad-input-bc-t`…), lida pelo
     * mad-ui.css com a borda de hoje como reserva — sem a prop, nada muda. Os
     * lados que não estão na lista ficam com a borda padrão. Em cima e embaixo
     * vai também `--mad-input-bx-*` (espessura além de 1px), que o CSS tira do
     * padding: a altura do campo não muda. O foco e o vermelho de erro continuam
     * vencendo (regras mais fortes no CSS).
     */
    public static function inputBorder(mixed $color, mixed $width = null, mixed $sides = null): string
    {
        $c = self::color($color);
        $w = 0;
        if (is_numeric($width) || (is_string($width) && preg_match('/^\s*\d+(\.\d+)?\s*px\s*$/i', $width))) {
            $w = (int) round((float) preg_replace('/px/i', '', (string) $width));
            $w = max(0, min(self::INPUT_BORDER_MAX, $w));
        }
        if ($c === '' && $w === 0) {
            return '';
        }

        $list = is_string($sides) ? strtolower(trim($sides)) : '';
        $chosen = ($list === '' || $list === 'all')
            ? array_keys(self::BORDER_SIDES)
            : array_values(array_intersect(array_keys(self::BORDER_SIDES), preg_split('/[\s,]+/', $list) ?: []));
        if ($chosen === []) {
            $chosen = array_keys(self::BORDER_SIDES);
        }

        $out = '';
        foreach ($chosen as $side) {
            $k = self::BORDER_SIDES[$side];
            if ($w > 0) {
                $out .= '--mad-input-bw-' . $k . ':' . $w . 'px;';
                if (($k === 't' || $k === 'b') && $w > 1) {
                    $out .= '--mad-input-bx-' . $k . ':' . ($w - 1) . 'px;';
                }
            }
            if ($c !== '') {
                $out .= '--mad-input-bc-' . $k . ':' . $c . ';';
            }
        }

        return $out;
    }

    /**
     * Alinhamento do valor digitado (`align="left|center|right"`, fórum #278):
     * a classe utilitária `.mad-text-*` do input VISÍVEL — o valor e o
     * placeholder seguem. Volta com o espaço na frente, ou `''` quando o valor
     * é o padrão do campo ou está fora da lista: sem a prop, nada muda.
     * `$default` é como o campo já se alinha sem a prop (o Spinner centraliza;
     * `''` = sempre emitir).
     */
    public static function alignClass(mixed $align, string $default = 'left'): string
    {
        return is_string($align) && in_array($align, ['left', 'center', 'right'], true) && $align !== $default
            ? ' mad-text-' . $align
            : '';
    }

    /** Tinta escura e clara do tema padrão (`--mad-text` do claro e do escuro). */
    private const INK_DARK  = '#18181b';
    private const INK_LIGHT = '#fafafa';

    /**
     * Tinta legível sobre um fundo hex OPACO: a de maior contraste WCAG entre
     * INK_DARK e INK_LIGHT. Fundo que não é hex (rgb(), var(), nome) ou que é
     * translúcido devolve `''` — sem saber a cor final, não adivinha.
     */
    public static function contrastInk(string $bg): string
    {
        if (!preg_match('/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', trim($bg), $m)) {
            return '';
        }
        $h = $m[1];
        if (strlen($h) <= 4) {
            $h = implode('', array_map(static fn ($c) => $c . $c, str_split($h)));
        }
        if (strlen($h) === 8 && strtolower(substr($h, 6, 2)) !== 'ff') {
            return '';
        }

        $lum = static function (string $hex6): float {
            $ch = static function (int $v): float {
                $c = $v / 255;
                return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            };
            return 0.2126 * $ch(hexdec(substr($hex6, 0, 2)))
                 + 0.7152 * $ch(hexdec(substr($hex6, 2, 2)))
                 + 0.0722 * $ch(hexdec(substr($hex6, 4, 2)));
        };

        $l      = $lum(substr($h, 0, 6));
        $dark   = ($l + 0.05) / ($lum(ltrim(self::INK_DARK, '#')) + 0.05);
        $light  = ($lum(ltrim(self::INK_LIGHT, '#')) + 0.05) / ($l + 0.05);

        return $dark >= $light ? self::INK_DARK : self::INK_LIGHT;
    }

    /**
     * Estilo do TEXTO do `<mad-separator label="…">`: `label-color`, `label-size`,
     * `label-weight`, `label-italic`, `label-underline`, `label-uppercase`,
     * `label-letter-spacing` (fórum #241).
     *
     * Mesmos nomes do estilo do label dos campos, mas sai como declaração direta
     * no `<span class="mad-sep-text">`, e não como `--mad-label-*`: o separador
     * mora dentro de um `<mad-form label-*>`, e var com o mesmo nome herdaria o
     * estilo dos labels da tela. Nada válido → `''` e o span fica sem `style`.
     */
    public static function separatorTextStyle(
        mixed $color,
        mixed $size = null,
        mixed $weight = null,
        mixed $italic = null,
        mixed $underline = null,
        mixed $uppercase = null,
        mixed $letterSpacing = null
    ): string {
        $out = '';

        $c = self::color($color);
        if ($c !== '') {
            $out .= 'color:' . $c . ';';
        }

        $s = is_scalar($size) ? self::length((string) $size) : '';
        if ($s !== '') {
            $out .= 'font-size:' . $s . ';';
        }

        $w = is_scalar($weight) ? strtolower(trim((string) $weight)) : '';
        if ($w === 'normal' || $w === 'bold') {
            $out .= 'font-weight:' . $w . ';';
        }

        if (self::flag($italic)) {
            $out .= 'font-style:italic;';
        }
        if (self::flag($underline, 'underline')) {
            $out .= 'text-decoration:underline;';
        }
        if (self::flag($uppercase, 'uppercase')) {
            $out .= 'text-transform:uppercase;';
        }

        $ls = is_scalar($letterSpacing) ? self::letterSpacing((string) $letterSpacing) : '';
        if ($ls !== '') {
            $out .= 'letter-spacing:' . $ls . ';';
        }

        return $out;
    }

    /**
     * Famílias de fonte que a tela pode escolher por nome (fórum #321): a mesma
     * lista do editor de temas (Fonte do texto, `--mad-input-font`). Só a chave
     * entra no Blade; a pilha de fontes sai daqui — nada de `font-family` livre,
     * que abriria injeção de CSS.
     */
    public const FONT_FAMILIES = [
        'inter'   => "'Inter', system-ui, -apple-system, BlinkMacSystemFont, sans-serif",
        'apple'   => "-apple-system, BlinkMacSystemFont, 'Segoe UI', system-ui, sans-serif",
        'roboto'  => "'Roboto', system-ui, sans-serif",
        'geist'   => "'Geist', system-ui, sans-serif",
        'manrope' => "'Manrope', system-ui, sans-serif",
        'poppins' => "'Poppins', system-ui, sans-serif",
        'mono'    => "'JetBrains Mono', 'Fira Code', monospace",
        'system'  => 'system-ui, sans-serif',
    ];

    /** Peso do texto por nome — o mesmo vocabulário do `<mad-text weight>`. */
    private const FONT_WEIGHTS = ['normal' => '400', 'medium' => '500', 'semibold' => '600', 'bold' => '700'];

    /** Pilha de fontes da chave (`roboto`), ou `''` quando a chave não está na lista. */
    public static function fontFamily(mixed $key): string
    {
        $k = is_scalar($key) ? strtolower(trim((string) $key)) : '';

        return self::FONT_FAMILIES[$k] ?? '';
    }

    /**
     * Aparência do título ou do subtítulo da `<mad-form-section>` (fórum #321):
     * `{prefix}-color`, `-size`, `-weight`, `-italic` e `-font` viram
     * `--mad-section-{prefix}-*`, lidas pelo mad-ui.css com o valor padrão como
     * fallback. Valor fora da regra fica de fora; nada válido → `''`.
     */
    public static function sectionTextVars(
        string $prefix,
        mixed $color,
        mixed $size = null,
        mixed $weight = null,
        mixed $italic = null,
        mixed $font = null
    ): string {
        $p   = '--mad-section-' . $prefix;
        $out = '';

        $c = self::color($color);
        if ($c !== '') {
            $out .= $p . '-color:' . $c . ';';
        }

        $s = is_scalar($size) ? self::length((string) $size) : '';
        if ($s !== '') {
            $out .= $p . '-size:' . $s . ';';
        }

        $w = is_scalar($weight) ? strtolower(trim((string) $weight)) : '';
        if (isset(self::FONT_WEIGHTS[$w])) {
            $out .= $p . '-weight:' . self::FONT_WEIGHTS[$w] . ';';
        }

        if (self::flag($italic)) {
            $out .= $p . '-style:italic;';
        }

        $f = self::fontFamily($font);
        if ($f !== '') {
            $out .= $p . '-font:' . $f . ';';
        }

        return $out;
    }

    /**
     * `letter-spacing`: número = px, aceita negativo (`-0.5`) e `normal`. Só
     * medida simples — `calc()`/`var()` ficam de fora, porque aqui não há caso.
     */
    private static function letterSpacing(string $v): string
    {
        $v = trim($v);
        if (strtolower($v) === 'normal') {
            return 'normal';
        }
        if (!preg_match('/^-?\d*\.?\d+(' . self::LENGTH_UNITS . ')?$/i', $v)) {
            return '';
        }

        return is_numeric($v) ? $v . 'px' : $v;
    }

    /** `--mad-{prefix}-color/-size/-weight/-style` — compartilhado por label e input. */
    private static function textVars(string $prefix, mixed $color, mixed $size, mixed $weight, mixed $italic): string
    {
        $out = '';

        $c = self::color($color);
        if ($c !== '') {
            $out .= '--mad-' . $prefix . '-color:' . $c . ';';
        }

        $s = is_scalar($size) ? self::length((string) $size) : '';
        if ($s !== '') {
            $out .= '--mad-' . $prefix . '-size:' . $s . ';';
        }

        $w = is_scalar($weight) ? strtolower(trim((string) $weight)) : '';
        if ($w === 'normal' || $w === 'bold') {
            $out .= '--mad-' . $prefix . '-weight:' . $w . ';';
        }

        if (self::flag($italic)) {
            $out .= '--mad-' . $prefix . '-style:italic;';
        }

        return $out;
    }

    /**
     * Atributo booleano de template: sem valor chega como `true`
     * (`<mad-input-field label-italic>`); `"false"`/`"0"`/`""` desligam. O próprio
     * nome do efeito (`label-italic="italic"`, `label-underline="underline"`)
     * também liga.
     */
    private static function flag(mixed $v, string $word = 'italic'): bool
    {
        if (is_bool($v)) {
            return $v;
        }
        if (!is_scalar($v)) {
            return false;
        }

        $v = strtolower(trim((string) $v));

        return $v === $word || filter_var($v, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * UM track de `grid-template-columns` / `grid-template-rows`.
     *
     * Diferença da length(): aceita `fr` e `minmax()`, e o fallback é `1fr` —
     * nunca `''`. Devolver vazio aqui reintroduziria justamente a falha FATAL
     * que motivou o arquivo.
     */
    public static function track(string $v): string
    {
        $v = trim($v);

        if ($v === '') {
            return '1fr';
        }

        if (preg_match('/^\d*\.?\d+fr$/i', $v)) {
            return $v;
        }

        return self::length($v, '1fr');
    }

    /**
     * Template COMPLETO de grid (`"140 1fr 80"` → `"140px 1fr 80px"`).
     *
     * Cada track é normalizado individualmente, então uma largura mal escrita
     * degrada só a própria coluna em vez de invalidar a declaração e empilhar a
     * tela inteira.
     *
     * O split respeita parênteses: `minmax(80px, 1fr)` e `repeat(2, 1fr)` têm
     * espaço DENTRO da função e não podem ser quebrados no meio.
     *
     * Entrada vazia → `''` (o caller decide o default dele).
     */
    public static function template(string $v): string
    {
        $v = trim($v);

        if ($v === '') {
            return '';
        }

        $out = [];
        foreach (self::splitTopLevel($v) as $token) {
            $out[] = self::track($token);
        }

        return implode(' ', $out);
    }

    /**
     * Template de grid com as colunas em `%` descontando o gap (fórum #205).
     *
     * Em CSS o `%` de um track é da largura INTEIRA da grade e o `gap` entra por
     * fora: `70% 30%` com gap de 16px ocupa 100% + 16px e a última coluna passa
     * da borda direita — no modal do detalhe, o campo encostava na borda. Aqui
     * cada `N%` vira `calc(N% - <N% da soma dos gaps>px)`: o `%` passa a ser da
     * largura útil, sem os espaços entre colunas. `70% 30%` enche a linha e
     * `50% 25%` continua deixando um quarto livre.
     *
     * Só o `N%` solto muda; `fr`, `px`, `auto`, `minmax()` e `calc()` saem como
     * `template()` devolve. Com `repeat()` o número de colunas não se sabe aqui
     * (`auto-fill`), então nada é descontado.
     */
    public static function templateNetOfGap(string $v, float $gapPx): string
    {
        $tracks = self::splitTopLevel(self::template($v));
        $gaps   = $gapPx * (count($tracks) - 1);

        if ($gaps <= 0 || preg_grep('/^repeat\(/i', $tracks)) {
            return implode(' ', $tracks);
        }

        foreach ($tracks as $i => $track) {
            if (preg_match('/^(\d*\.?\d+)%$/', $track, $m)) {
                $off = rtrim(rtrim(number_format($gaps * (float) $m[1] / 100, 2, '.', ''), '0'), '.');
                if ($off !== '0') {
                    $tracks[$i] = "calc({$track} - {$off}px)";
                }
            }
        }

        return implode(' ', $tracks);
    }

    /** Quebra por espaços que estão FORA de parênteses. */
    private static function splitTopLevel(string $v): array
    {
        $tokens = [];
        $buf    = '';
        $depth  = 0;

        foreach (str_split($v) as $ch) {
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth = max(0, $depth - 1);
            }

            if ($depth === 0 && ($ch === ' ' || $ch === "\t" || $ch === "\n" || $ch === "\r")) {
                if ($buf !== '') {
                    $tokens[] = $buf;
                    $buf      = '';
                }
                continue;
            }

            $buf .= $ch;
        }

        if ($buf !== '') {
            $tokens[] = $buf;
        }

        return $tokens;
    }
}
