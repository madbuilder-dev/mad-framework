<?php

namespace Mad\Support;

/**
 * Cor livre do botão cheio (fórum #636): `<mad-bulk-action color="…">` e
 * `<mad-btn bg="…">`.
 *
 * É a mesma "Cor custom" das ações da linha, só que ali a cor pinta o ícone e
 * aqui ela é o FUNDO. Por isso a conferência vai além do formato
 * ({@see CssUnits::color()}): o valor é lido como cor e o que sai daqui é
 * sempre um `#rrggbb` calculado. Nada do texto escrito na tela chega ao HTML,
 * e o que não é cor devolve `''` (o botão fica como sem cor).
 *
 * Aceita: `#rgb`, `#rgba`, `#rrggbb`, `#rrggbbaa`, `rgb()`/`rgba()`,
 * `hsl()`/`hsla()` (com vírgula ou espaço) e os nomes de cor do CSS. Cor
 * translúcida é achatada sobre o branco: o botão fica igual nos dois temas e a
 * tinta calculada vale. `var(--x)` fica de fora: não dá para garantir texto
 * legível sobre uma cor que só o navegador conhece (cor do tema é a variante).
 */
final class ButtonFill
{
    /** Contraste mínimo do texto sobre o fundo (WCAG AA). */
    public const MIN_CONTRAST = 4.5;

    /** Quanto o hover escurece (ou clareia) o fundo — os 15% das variantes. */
    private const HOVER = 0.15;

    /**
     * As declarações do `style` do botão, ou `''` sem cor válida. O desenho
     * (inclusive hover, link e "carregando") é da classe `mad-btn-fill`.
     */
    public static function style(mixed $v): string
    {
        $bg = self::hex($v);
        if ($bg === '') {
            return '';
        }
        $ink = self::ink($bg);

        return '--mad-btn-fill:' . $bg
            . ';--mad-btn-fill-hover:' . self::hover($bg, $ink)
            . ';--mad-btn-fill-ink:' . $ink . ';';
    }

    /** A cor como `#rrggbb` opaco, ou `''` quando o valor não é uma cor. */
    public static function hex(mixed $v): string
    {
        $v = strtolower(CssUnits::color($v));
        if ($v === '') {
            return '';
        }

        if ($v[0] === '#') {
            $rgba = self::fromHex(substr($v, 1));
        } elseif (preg_match('/^(rgb|hsl)a?\((.+)\)$/', $v, $m)) {
            $rgba = self::fromFunction($m[1], trim($m[2]));
        } else {
            $rgba = isset(self::NAMES[$v]) ? self::fromHex(self::NAMES[$v]) : null;
        }
        if ($rgba === null || $rgba[3] <= 0.0) {
            return '';
        }

        [$r, $g, $b, $a] = $rgba;

        return self::toHex(array_map(static fn (float $c): float => $c * $a + 255 * (1 - $a), [$r, $g, $b]));
    }

    /**
     * Tinta do texto e do ícone: a do tema padrão ({@see CssUnits::contrastInk()})
     * e, no tom médio em que ela não chega ao mínimo, preto ou branco puro — um
     * dos dois sempre chega.
     */
    public static function ink(string $bg): string
    {
        $ink = CssUnits::contrastInk($bg);
        if (self::contrast($bg, $ink) >= self::MIN_CONTRAST) {
            return $ink;
        }

        return self::contrast($bg, '#000000') >= self::contrast($bg, '#ffffff') ? '#000000' : '#ffffff';
    }

    /** Fundo do hover: mais escuro; mais claro quando escurecer some ou apaga o texto. */
    private static function hover(string $bg, string $ink): string
    {
        $dark = self::mix($bg, 0);
        // Fundo quase preto: escurecer não muda nada na tela.
        if (self::contrast($bg, $dark) >= 1.05 && self::contrast($dark, $ink) >= self::MIN_CONTRAST) {
            return $dark;
        }

        return self::mix($bg, 255);
    }

    private static function mix(string $hex, int $to): string
    {
        return self::toHex(array_map(
            static fn (float $c): float => $c * (1 - self::HOVER) + $to * self::HOVER,
            array_slice(self::fromHex(substr($hex, 1)), 0, 3)
        ));
    }

    /** Contraste WCAG entre dois `#rrggbb`. */
    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $ch = array_map(static function (float $v): float {
            $c = $v / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::fromHex(substr($hex, 1)));

        return 0.2126 * $ch[0] + 0.7152 * $ch[1] + 0.0722 * $ch[2];
    }

    /** @param list<float> $rgb */
    private static function toHex(array $rgb): string
    {
        return vsprintf('#%02x%02x%02x', array_map(
            static fn (float $c): int => (int) max(0, min(255, round($c))),
            $rgb
        ));
    }

    /** @return array{0: float, 1: float, 2: float, 3: float}|null */
    private static function fromHex(string $h): ?array
    {
        if (strlen($h) === 3 || strlen($h) === 4) {
            $h = implode('', array_map(static fn (string $c): string => $c . $c, str_split($h)));
        }
        if (strlen($h) !== 6 && strlen($h) !== 8) {
            return null;
        }
        $p = array_map(static fn (string $c): float => (float) hexdec($c), str_split($h, 2));

        return [$p[0], $p[1], $p[2], isset($p[3]) ? $p[3] / 255 : 1.0];
    }

    /**
     * Argumentos de `rgb()`/`hsl()`: três canais e a opacidade opcional,
     * separados por vírgula ou por espaço (com `/` antes da opacidade).
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    private static function fromFunction(string $fn, string $args): ?array
    {
        $n   = '(\d{1,3}(?:\.\d{1,6})?|\.\d{1,6})';
        $sep = str_contains($args, ',')
            ? ['\s*,\s*', '\s*,\s*']
            : ['\s+', '\s*\/\s*'];
        $re = '/^' . $n . '(%?)' . $sep[0] . $n . '(%?)' . $sep[0] . $n . '(%?)(?:' . $sep[1] . $n . '(%?))?$/';
        if (!preg_match($re, $args, $m)) {
            return null;
        }
        $a = isset($m[7]) && $m[7] !== '' ? min(1.0, (float) $m[7] / (($m[8] ?? '') === '%' ? 100 : 1)) : 1.0;

        if ($fn === 'rgb') {
            // Os três em porcentagem ou os três em número, como no CSS.
            if ($m[2] !== $m[4] || $m[4] !== $m[6]) {
                return null;
            }
            $c = static fn (string $x): float => min(255.0, $m[2] === '%' ? $x * 255 / 100 : (float) $x);

            return [$c($m[1]), $c($m[3]), $c($m[5]), $a];
        }

        if ($m[2] !== '' || $m[4] !== '%' || $m[6] !== '%') {
            return null;
        }
        $h = fmod((float) $m[1], 360.0) / 30;
        $s = min(1.0, $m[3] / 100);
        $l = min(1.0, $m[5] / 100);
        $f = static function (int $n) use ($h, $s, $l): float {
            $k = fmod($n + $h, 12.0);

            return 255 * ($l - $s * min($l, 1 - $l) * max(-1.0, min($k - 3, 9 - $k, 1.0)));
        };

        return [$f(0), $f(8), $f(4), $a];
    }

    /** Nomes de cor do CSS (sem `transparent`, `currentcolor` e cores de sistema). */
    private const NAMES = [
        'aliceblue' => 'f0f8ff', 'antiquewhite' => 'faebd7', 'aqua' => '00ffff', 'aquamarine' => '7fffd4',
        'azure' => 'f0ffff', 'beige' => 'f5f5dc', 'bisque' => 'ffe4c4', 'black' => '000000',
        'blanchedalmond' => 'ffebcd', 'blue' => '0000ff', 'blueviolet' => '8a2be2', 'brown' => 'a52a2a',
        'burlywood' => 'deb887', 'cadetblue' => '5f9ea0', 'chartreuse' => '7fff00', 'chocolate' => 'd2691e',
        'coral' => 'ff7f50', 'cornflowerblue' => '6495ed', 'cornsilk' => 'fff8dc', 'crimson' => 'dc143c',
        'cyan' => '00ffff', 'darkblue' => '00008b', 'darkcyan' => '008b8b', 'darkgoldenrod' => 'b8860b',
        'darkgray' => 'a9a9a9', 'darkgreen' => '006400', 'darkgrey' => 'a9a9a9', 'darkkhaki' => 'bdb76b',
        'darkmagenta' => '8b008b', 'darkolivegreen' => '556b2f', 'darkorange' => 'ff8c00', 'darkorchid' => '9932cc',
        'darkred' => '8b0000', 'darksalmon' => 'e9967a', 'darkseagreen' => '8fbc8f', 'darkslateblue' => '483d8b',
        'darkslategray' => '2f4f4f', 'darkslategrey' => '2f4f4f', 'darkturquoise' => '00ced1', 'darkviolet' => '9400d3',
        'deeppink' => 'ff1493', 'deepskyblue' => '00bfff', 'dimgray' => '696969', 'dimgrey' => '696969',
        'dodgerblue' => '1e90ff', 'firebrick' => 'b22222', 'floralwhite' => 'fffaf0', 'forestgreen' => '228b22',
        'fuchsia' => 'ff00ff', 'gainsboro' => 'dcdcdc', 'ghostwhite' => 'f8f8ff', 'gold' => 'ffd700',
        'goldenrod' => 'daa520', 'gray' => '808080', 'green' => '008000', 'greenyellow' => 'adff2f',
        'grey' => '808080', 'honeydew' => 'f0fff0', 'hotpink' => 'ff69b4', 'indianred' => 'cd5c5c',
        'indigo' => '4b0082', 'ivory' => 'fffff0', 'khaki' => 'f0e68c', 'lavender' => 'e6e6fa',
        'lavenderblush' => 'fff0f5', 'lawngreen' => '7cfc00', 'lemonchiffon' => 'fffacd', 'lightblue' => 'add8e6',
        'lightcoral' => 'f08080', 'lightcyan' => 'e0ffff', 'lightgoldenrodyellow' => 'fafad2', 'lightgray' => 'd3d3d3',
        'lightgreen' => '90ee90', 'lightgrey' => 'd3d3d3', 'lightpink' => 'ffb6c1', 'lightsalmon' => 'ffa07a',
        'lightseagreen' => '20b2aa', 'lightskyblue' => '87cefa', 'lightslategray' => '778899', 'lightslategrey' => '778899',
        'lightsteelblue' => 'b0c4de', 'lightyellow' => 'ffffe0', 'lime' => '00ff00', 'limegreen' => '32cd32',
        'linen' => 'faf0e6', 'magenta' => 'ff00ff', 'maroon' => '800000', 'mediumaquamarine' => '66cdaa',
        'mediumblue' => '0000cd', 'mediumorchid' => 'ba55d3', 'mediumpurple' => '9370db', 'mediumseagreen' => '3cb371',
        'mediumslateblue' => '7b68ee', 'mediumspringgreen' => '00fa9a', 'mediumturquoise' => '48d1cc', 'mediumvioletred' => 'c71585',
        'midnightblue' => '191970', 'mintcream' => 'f5fffa', 'mistyrose' => 'ffe4e1', 'moccasin' => 'ffe4b5',
        'navajowhite' => 'ffdead', 'navy' => '000080', 'oldlace' => 'fdf5e6', 'olive' => '808000',
        'olivedrab' => '6b8e23', 'orange' => 'ffa500', 'orangered' => 'ff4500', 'orchid' => 'da70d6',
        'palegoldenrod' => 'eee8aa', 'palegreen' => '98fb98', 'paleturquoise' => 'afeeee', 'palevioletred' => 'db7093',
        'papayawhip' => 'ffefd5', 'peachpuff' => 'ffdab9', 'peru' => 'cd853f', 'pink' => 'ffc0cb',
        'plum' => 'dda0dd', 'powderblue' => 'b0e0e6', 'purple' => '800080', 'rebeccapurple' => '663399',
        'red' => 'ff0000', 'rosybrown' => 'bc8f8f', 'royalblue' => '4169e1', 'saddlebrown' => '8b4513',
        'salmon' => 'fa8072', 'sandybrown' => 'f4a460', 'seagreen' => '2e8b57', 'seashell' => 'fff5ee',
        'sienna' => 'a0522d', 'silver' => 'c0c0c0', 'skyblue' => '87ceeb', 'slateblue' => '6a5acd',
        'slategray' => '708090', 'slategrey' => '708090', 'snow' => 'fffafa', 'springgreen' => '00ff7f',
        'steelblue' => '4682b4', 'tan' => 'd2b48c', 'teal' => '008080', 'thistle' => 'd8bfd8',
        'tomato' => 'ff6347', 'turquoise' => '40e0d0', 'violet' => 'ee82ee', 'wheat' => 'f5deb3',
        'white' => 'ffffff', 'whitesmoke' => 'f5f5f5', 'yellow' => 'ffff00', 'yellowgreen' => '9acd32',
    ];
}
