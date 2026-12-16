<?php

namespace Mad\Support;

/**
 * MadColorFormatter — transformador de célula para coluna que guarda o CÓDIGO
 * de uma cor (o que o `<mad-color-field>` grava: `#2196F3`).
 *
 * Tokens (escolhidos no "Transformador" da coluna no builder):
 *   color        só a amostra; o código fica na dica e para o leitor de tela
 *   color-label  a amostra com o código ao lado
 *
 * Aceita hexadecimal de 3, 4, 6 ou 8 dígitos, com ou sem `#`. O código aparece
 * e é exportado como foi gravado; só o `style` leva o `#` que faltar.
 *
 *   - valor vazio → célula vazia;
 *   - valor que não é cor (nome de cor, HTML…) → o texto, escapado, sem `style`;
 *   - exportação (CSV/XLSX/PDF) → o código gravado, sem HTML (plain()).
 *
 * O HTML sai RAW no grid (GridColumn::renderValue tem branch dedicado antes
 * do escape). Só `css()` alimenta o `style`, e ele devolve a cor ou nada.
 */
class MadColorFormatter
{
    public const TOKENS = ['color', 'color-label'];

    /** 3, 4, 6 ou 8 dígitos hexadecimais. `D`: o `$` não aceita a quebra de linha do fim. */
    private const HEX_RE = '/^#?([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/iD';

    public static function isColorToken(string $token): bool
    {
        return in_array(strtolower(trim($token)), self::TOKENS, true);
    }

    /** O valor como texto, aparado; '' para nulo, vazio ou o que não vira texto. */
    public static function plain(mixed $value): string
    {
        return MadIconFormatter::plain($value);
    }

    /** A cor pronta para o CSS (`#2196F3`), ou '' quando o valor não é uma cor. */
    public static function css(string $code): string
    {
        return preg_match(self::HEX_RE, $code, $m) === 1 ? '#' . $m[1] : '';
    }

    public static function render(mixed $value, string $mode): string
    {
        $code = self::plain($value);
        if ($code === '') {
            return '';
        }
        $text = htmlspecialchars($code, ENT_QUOTES);
        $css  = self::css($code);
        if ($css === '') {
            return $text;
        }

        // Com o código ao lado, a dica só repetiria o que já está escrito.
        $open = strtolower(trim($mode)) === 'color-label'
            ? '<span class="mad-dg-color mad-dg-color--label">'
            : '<span class="mad-dg-color" title="' . $text . '">';

        return $open
            . '<span class="mad-dg-color-swatch" style="--mad-dg-color:' . $css . '" aria-hidden="true"></span>'
            . '<span class="mad-dg-color-code">' . $text . '</span>'
            . '</span>';
    }
}
