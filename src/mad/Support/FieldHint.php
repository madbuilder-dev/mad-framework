<?php

namespace Mad\Support;

/**
 * ⓘ ao lado do rótulo do campo (`hint-icon`).
 *
 * A ajuda do campo (`hint`) aparece embaixo do controle e ocupa uma linha. Com
 * `hint-icon` ela vai para um ⓘ depois do rótulo, como já acontece no cabeçalho
 * das colunas do `<mad-field-list>`, e abre no hover, no foco e no toque.
 *
 *   <mad-input-field label="CPF" hint="Só números" hint-icon />        → ⓘ "Só números", nada embaixo
 *   <mad-input-field label="CPF" hint="Só números" hint-icon="Do titular" /> → ⓘ "Do titular", hint embaixo
 *   <mad-input-field hint="Só números" hint-icon />                    → ⓘ sozinho na linha do rótulo
 *
 * Campo sem rótulo (fórum #592): o ⓘ vai para uma linha de rótulo só com ele
 * (`iconLine`), na altura de um rótulo — o controle fica alinhado com os
 * vizinhos que têm rótulo, igual ao contorno antigo de escrever "." no rótulo.
 * Sem `hint-icon`, a ajuda continua embaixo.
 *
 * O ⓘ é um `<button type="button">` dentro do `<label>`: conteúdo interativo não
 * repassa o clique ao controle (o toque no celular abre a dica, não o teclado).
 * O texto vai em `data-mad-title`, que o tooltip global do mad-ui.js desenha
 * fora de qualquer `overflow:hidden`, e no `aria-label`. Nada de texto dentro do
 * botão: o `textContent` do rótulo continua sendo só o nome do campo (a mensagem
 * "O campo X é obrigatório" é montada a partir dele).
 *
 * HTML na dica (fórum #576): o ⓘ e a linha embaixo aceitam HTML LIMPO — imagem,
 * lista, tabela, negrito, itálico, parágrafo, quebra. Com tag, o texto passa pelo
 * mesmo limpador do `<mad-display-field html>` (MadHtmlSanitizer): sai script,
 * iframe, `on*`, `javascript:` e `data:` que não é imagem. Texto simples sai como
 * está (só ganha `<br>` nas quebras de linha, embaixo do campo).
 */
final class FieldHint
{
    /**
     * Tags de bloco. Quebra de linha encostada nelas é só o jeito de escrever
     * (uma tag por linha) e não vira linha em branco.
     */
    private const BLOCK = 'p|div|ul|ol|li|dl|dt|dd|table|thead|tbody|tfoot|tr|td|th|caption|colgroup|col|h[1-6]|blockquote|pre|figure|figcaption|hr|br';

    /** Bloco que o navegador não aceita dentro de `<p>` (fecha o `<p>` antes dele). */
    private const BLOCK_NOT_IN_P = 'p|div|ul|ol|li|dl|dt|dd|table|thead|tbody|tfoot|tr|td|th|caption|colgroup|col|h[1-6]|blockquote|pre|figure|figcaption|hr';

    /**
     * Separa o texto do ⓘ e o que continua embaixo do campo.
     *
     * @return array{0: string, 1: string} [texto do ⓘ, hint que fica embaixo]
     */
    public static function split(mixed $hintIcon, mixed $hint, mixed $label = null): array
    {
        $hint = is_scalar($hint) ? (string) $hint : '';

        // Até a 5.421.x o campo sem rótulo devolvia a ajuda para baixo. Desde a
        // 5.422.0 (fórum #592) o ⓘ vai para a linha só com ele (`iconLine`), com
        // ou sem rótulo. O rótulo serve à dica do Manual do sistema (abaixo).
        if ($hintIcon === null || $hintIcon === false || $hintIcon === '' || $hintIcon === 'false' || $hintIcon === '0' || $hintIcon === 0) {
            $own = ['', $hint];
        } elseif ($hintIcon === true || $hintIcon === 'true' || $hintIcon === '1' || $hintIcon === 1 || $hintIcon === 'hint-icon') {
            $own = [trim($hint), ''];
        } else {
            $own = [is_scalar($hintIcon) ? trim((string) $hintIcon) : '', $hint];
        }

        // "Dica ⓘ nos campos" do Manual do sistema (fórum #600): só quando o
        // campo não tem Dica própria — nem no ⓘ, nem embaixo.
        if ($own[0] === '' && trim($own[1]) === '' && $label !== null && $label !== '') {
            $manual = \Mad\Help\ManualFieldTips::forLabel($label);
            if ($manual !== '') {
                return [$manual, $own[1]];
            }
        }

        return $own;
    }

    /** O ⓘ (vazio quando não há texto). */
    public static function icon(string $tip): string
    {
        if ($tip === '') {
            return '';
        }
        // O balão do ⓘ desenha HTML (o tooltip global do mad-ui.js, que limpa de
        // novo antes de pôr na tela); o aria-label leva só o texto.
        $tip = self::html($tip);
        if ($tip === '') {
            return '';
        }
        $attr  = htmlspecialchars($tip, ENT_QUOTES, 'UTF-8');
        $aria  = htmlspecialchars(self::plain($tip), ENT_QUOTES, 'UTF-8');

        return '<button type="button" class="mad-label-hint" data-mad-title="' . $attr . '" aria-label="' . $aria . '">'
            . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg></button>';
    }

    /**
     * Linha do rótulo só com o ⓘ, para o campo sem rótulo (fórum #592). Mesma
     * classe do rótulo (`.mad-label`): a mesma altura, e o asterisco do
     * `required-when` (mad-ui.js) entra no mesmo lugar do fixo. É um `<div>`,
     * não um `<label>`: a dica não vira o nome do campo. Vazio sem dica.
     *
     * @param string $star o asterisco de obrigatório do campo (`$reqStar`), ou ''
     */
    public static function iconLine(string $tip, string $star = ''): string
    {
        $icon = self::icon($tip);
        if ($icon === '') {
            return '';
        }

        return '<div class="mad-label mad-label--hint-only">' . $star . $icon . '</div>';
    }

    /**
     * A linha da dica embaixo do campo (`<p class="mad-field-hint" data-field-error>`),
     * que também mostra o erro de validação. Dica com lista, tabela ou parágrafo
     * sai num `<div>`: dentro de `<p>` o navegador fecha o `<p>` antes do bloco e
     * a lista ficava fora da linha (e não sumia quando o erro tomava o lugar).
     *
     * @param mixed       $error null quando o campo não tem erro
     */
    public static function line(mixed $name, mixed $hint, mixed $error = null, string $style = ''): string
    {
        $isError = $error !== null;
        $content = $isError ? (is_scalar($error) ? (string) $error : '') : self::below($hint);
        $tag     = !$isError && preg_match('#<(?:' . self::BLOCK_NOT_IN_P . ')\b#i', $content) ? 'div' : 'p';
        $style   = $style !== '' ? ' style="' . self::e($style) . '"' : '';

        return '<' . $tag . ' class="mad-field-hint' . ($isError ? ' mad-error' : '') . '" data-field-error="'
            . self::e(is_scalar($name) ? (string) $name : '') . '"' . $style . '>' . $content . '</' . $tag . '>';
    }

    /** A dica embaixo do `<mad-display-field>` (sem erro de validação). */
    public static function display(mixed $hint): string
    {
        $content = self::below($hint);
        if ($content === '') {
            return '';
        }
        $tag = preg_match('#<(?:' . self::BLOCK_NOT_IN_P . ')\b#i', $content) ? 'div' : 'p';

        return '<' . $tag . ' class="mad-display-field-hint">' . $content . '</' . $tag . '>';
    }

    /**
     * O conteúdo da linha embaixo do campo: HTML limpo e as quebras de linha do
     * texto como `<br>` (linhas em branco seguidas viram uma, como no ⓘ).
     */
    public static function below(mixed $hint): string
    {
        $html = self::html($hint);
        if ($html === '') {
            return '';
        }

        return self::breaks($html);
    }

    /**
     * Texto da dica pronto para a tela: com tag, limpo pelo MadHtmlSanitizer;
     * texto simples, como veio (entidade já escrita não é escapada de novo).
     */
    public static function html(mixed $text): string
    {
        $text = is_scalar($text) ? (string) $text : '';
        if (trim($text) === '') {
            return '';
        }

        return self::hasTags($text) ? self::assetImages(\Mad\Util\MadHtmlSanitizer::sanitize($text)) : $text;
    }

    /**
     * Imagem do projeto na forma que o Studio grava (`images/<nome>`, sem barra,
     * a mesma do `<mad-image>`) vai pelo asset(): relativa à página, quebraria em
     * toda tela fora da raiz e em app servido em subdiretório. Barra inicial,
     * esquema (`https:`, `data:`) e âncora ficam como foram escritos.
     */
    private static function assetImages(string $html): string
    {
        if (!function_exists('asset') || stripos($html, '<img') === false) {
            return $html;
        }

        return (string) preg_replace_callback('#(<img\b[^>]*?\ssrc=")([^"]*)(")#i', static function (array $m): string {
            $src = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($src === '' || preg_match('#^(?:[a-z][a-z0-9+.\-]*:|/|\#|\?)#i', $src)) {
                return $m[0];
            }

            return $m[1] . htmlspecialchars(asset($src), ENT_QUOTES, 'UTF-8') . $m[3];
        }, $html);
    }

    /** O texto tem tag HTML (`<b>`, `</p>`, `<!--`)? `a < b` não tem. */
    public static function hasTags(string $text): bool
    {
        return (bool) preg_match('#<[a-zA-Z!/?]#', $text);
    }

    /**
     * Quebra de linha vira `<br>`. Espaço no fim da linha sai, linhas em branco
     * seguidas viram uma, e a quebra encostada numa tag de bloco (a lista ou a
     * tabela escrita uma tag por linha, o `<br>` seguido de Enter) sai: senão
     * cada uma virava uma linha em branco.
     */
    public static function breaks(string $html): string
    {
        $t = str_replace(["\r\n", "\r"], "\n", $html);
        $t = (string) preg_replace('/[ \t]+\n/', "\n", $t);
        $t = (string) preg_replace('/\n{3,}/', "\n\n", $t);
        $t = trim($t);
        if (str_contains($t, '<')) {
            $t = (string) preg_replace('#\s*\n\s*(?=</?(?:' . self::BLOCK . ')\b)#i', '', $t);
            $t = (string) preg_replace('#(</?(?:' . self::BLOCK . ')\b[^>]*>)\s*\n\s*#i', '$1', $t);
        }

        return str_replace("\n", "<br>\n", $t);
    }

    /** Só o texto (aria-label): bloco e `<br>` viram espaço, para as palavras não grudarem. */
    private static function plain(string $html): string
    {
        if (!self::hasTags($html)) {
            return trim(html_entity_decode($html, ENT_QUOTES, 'UTF-8'));
        }
        $t = (string) preg_replace('#</?(?:' . self::BLOCK . ')\b[^>]*>#i', ' ', $html);
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8');

        return trim((string) preg_replace('/[ \t]{2,}/', ' ', $t));
    }

    private static function e(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES, 'UTF-8', true);
    }
}
