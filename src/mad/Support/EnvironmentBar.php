<?php

namespace Mad\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Faixa do ambiente (fórum #637): diz, no topo do app e na entrada, em qual
 * ambiente a pessoa está. Existe para ninguém testar no lugar errado.
 *
 * O nome e a cor vêm de `config('mad.environment')` (`.env` do servidor):
 *
 *  - `MAD_ENVIRONMENT_NAME` e `MAD_ENVIRONMENT_COLOR`: o que quem publica escolheu;
 *  - `MAD_STAGING=1`: o MadCloud escreve no Staging. Vence o nome, porque o
 *    Staging recebe junto as variáveis da produção;
 *  - `MAD_TEST_ONLINE=1`: a plataforma escreve no Teste Online.
 *
 * Sem nada disso, `current()` é null e a resposta não é tocada: o HTML sai
 * idêntico. A faixa entra no casco (logado, entrada e a tela de janela aberta
 * sozinha numa aba) no momento em que ele é montado, então resposta parcial,
 * JSON, arquivo e resposta em partes nunca passam por aqui.
 */
final class EnvironmentBar
{
    public const MARKER = 'data-mad-environment';

    /** Começo da faixa. É por ele que se sabe se a página já tem uma. */
    private const OPENING = '<div class="mad-environment-bar" ' . self::MARKER . '="';

    /** Altura da faixa. As telas usam `var(--mad-environment-height, 0px)`. */
    public const HEIGHT = 28;

    public const NAME_MAX = 30;

    public const DEFAULT_COLOR = 'orange';

    /**
     * Lista fechada: fundo e texto com contraste de pelo menos 4,5:1, iguais no
     * claro e no escuro. O valor da configuração só escolhe a linha, nunca vai
     * para o estilo.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const COLORS = [
        'orange' => ['#c2410c', '#ffffff'],
        'yellow' => ['#fbbf24', '#1c1917'],
        'green'  => ['#15803d', '#ffffff'],
        'blue'   => ['#1d4ed8', '#ffffff'],
        'red'    => ['#b91c1c', '#ffffff'],
        'gray'   => ['#374151', '#ffffff'],
    ];

    /** @return array{name: string, color: string}|null */
    public static function current(): ?array
    {
        $cfg = (array) config('mad.environment', []);

        if (filter_var($cfg['staging'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return ['name' => mad_t('mad.environment.staging'), 'color' => 'yellow'];
        }
        if (filter_var($cfg['test_online'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return ['name' => mad_t('mad.environment.test_online'), 'color' => 'blue'];
        }

        $name = self::cleanName($cfg['name'] ?? '');
        if ($name === '') {
            return null;
        }
        $color = is_string($cfg['color'] ?? null) ? strtolower(trim($cfg['color'])) : '';

        return ['name' => $name, 'color' => isset(self::COLORS[$color]) ? $color : self::DEFAULT_COLOR];
    }

    /**
     * O nome que pode ir para a tela: uma linha, até 30 caracteres, só letra
     * latina (com acento), número, espaço e `. - / ( )`. A plataforma recusa o
     * resto ao gravar; aqui o que não vale SAI, porque o `.env` pode ter sido
     * escrito à mão e uma faixa imperfeita avisa melhor que faixa nenhuma.
     */
    public static function cleanName(mixed $raw): string
    {
        if (! is_string($raw) || ! mb_check_encoding($raw, 'UTF-8')) {
            return '';
        }
        if (class_exists(\Normalizer::class)) {
            $raw = \Normalizer::normalize($raw, \Normalizer::FORM_C) ?: $raw;
        }
        $name = preg_replace('/\s+/u', ' ', $raw) ?? '';
        $name = preg_replace('/[^\p{Latin}0-9 .\-\/()]/u', '', $name) ?? '';

        return trim(mb_substr(trim($name), 0, self::NAME_MAX));
    }

    /**
     * Põe a faixa num casco já montado. Sem ambiente nomeado, não faz nada.
     *
     * @param  string  $kind  layout | login | iframe (o `public` não recebe)
     */
    public static function apply(Response $shell, string $kind = 'layout', ?Request $request = null): void
    {
        if (! in_array($kind, ['layout', 'login', 'iframe'], true)) {
            return;
        }
        // Tela aberta num quadro dentro do app: a página em volta já tem a
        // faixa. Sozinha numa aba (o navegador diz `document`), ganha a dela.
        if ($kind === 'iframe'
            && strtolower((string) ($request ?? request())->headers->get('Sec-Fetch-Dest', '')) !== 'document') {
            return;
        }

        $env = self::current();
        if ($env === null) {
            return;
        }
        $html = $shell->getContent();
        // Procura a faixa, não a palavra: um menu ou um nome de usuário pode ter
        // o texto da marca, e ele sai escapado, sem abrir a div.
        if (! is_string($html) || str_contains($html, self::OPENING)) {
            return;
        }
        $at = self::afterBodyTag($html);
        if ($at === null) {
            return;
        }

        $shell->setContent(substr($html, 0, $at) . self::html($env) . substr($html, $at));
        // O tamanho mudou: quem mandou calcula de novo.
        $shell->headers->remove('Content-Length');
    }

    /**
     * Logo depois do `<body ...>` de verdade: o primeiro fora de <script>,
     * <style>, <template>, <textarea>, <title>, <noscript> e comentário. Um
     * `<body>` de exemplo dentro de um texto não é a página.
     */
    private static function afterBodyTag(string $html): ?int
    {
        $open = '~<!--|<(script|style|template|textarea|title|noscript|body)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~i';
        $offset = 0;
        while (preg_match($open, $html, $m, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $end = $m[0][1] + strlen($m[0][0]);
            $tag = strtolower($m[1][0] ?? '');
            if ($tag === 'body') {
                return $end;
            }
            // Pula até o fechamento por busca simples: script grande não estoura
            // o limite da expressão regular.
            $closer = $tag === '' ? '-->' : '</' . $tag;
            $close = stripos($html, $closer, $end);
            if ($close === false) {
                return null;
            }
            $offset = $close + strlen($closer);
        }

        return null;
    }

    /** @param array{name: string, color: string} $env */
    private static function html(array $env): string
    {
        [$bg, $fg] = self::COLORS[$env['color']] ?? self::COLORS[self::DEFAULT_COLOR];

        // Texto comum, sem tabindex e sem região viva: o leitor de tela lê uma
        // vez, na ordem da página.
        return "\n<style " . self::MARKER . '-css>' . self::css() . '</style>'
            . self::OPENING . $env['color'] . '" role="note"'
            . ' style="background:' . $bg . ';color:' . $fg . '">'
            . '<span class="mad-environment-bar-label">' . e(mad_t('mad.environment.label')) . ' </span>'
            . '<span class="mad-environment-bar-name">' . e($env['name']) . '</span></div>' . "\n";
    }

    /**
     * A faixa é fixa e o resto desce a altura dela, sempre por
     * `--mad-environment-height`: zerar a variável (impressão, foto do manual)
     * devolve a tela inteira. Só existe na página que tem a faixa.
     *
     * O `html` na frente faz a regra valer também contra o CSS que a tela
     * carrega depois da faixa. Peça nova presa ao topo (`position: fixed; top: 0`) ou com altura de
     * `100vh` entra nesta lista.
     */
    private static function css(): string
    {
        $css = str_replace('HEIGHT', self::HEIGHT . 'px', <<<'CSS'
:root{--mad-environment-height:HEIGHT;--flyout-submenu-top:calc(74px + HEIGHT);--flyout-submenu-height:calc(100vh - 88px - HEIGHT)}
.mad-environment-bar{position:fixed;top:0;left:0;right:0;height:var(--mad-environment-height);z-index:2147481000;display:flex;align-items:center;justify-content:center;padding:0 12px;box-sizing:border-box;overflow:hidden;pointer-events:none;font:600 13px/1 var(--mad-font-family,system-ui,-apple-system,'Segoe UI',Roboto,sans-serif);letter-spacing:.01em;box-shadow:inset 0 -1px 0 rgba(0,0,0,.18)}
.mad-environment-bar-name{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;line-height:1.5}
.mad-environment-bar-label{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
body{top:var(--mad-environment-height)!important;height:calc(100% - var(--mad-environment-height))!important}
.mad-topbar,#mad_aside.right-panel,.mad-cc-drawer{top:var(--mad-environment-height)!important}
.mad-modal-overlay,.mad-drawer-overlay,.mad-dialog-overlay,.mad-confirm-overlay,.mad-lightbox-overlay,.mad-signature-fullscreen,.mad-pdv--fullscreen,.mad-pdv-overlay,.mad-pdv-receipt-wrap.is-preview,.mad-cmdk-overlay,.mad-cc-scrim,.mad-cc-drawer-scrim,#mad-chat-root,#mad-loader-overlay{top:var(--mad-environment-height)!important}
html .mad-lightbox-close{margin-top:var(--mad-environment-height)}
html .mad-modal{max-height:calc(100vh - 64px - var(--mad-environment-height))}
html .mad-modal-overlay--top>.mad-modal{max-height:calc(100dvh - 32px - var(--mad-environment-height))}
html body.builder-template-layout{--notch-toast-top:calc(68px + var(--mad-environment-height))}
html body.builder-template-layout:has(.notch-topmenu li){--notch-toast-top:calc(112px + var(--mad-environment-height))}
html body.mad-frameless:not(.mad-frameless-peek){--notch-toast-top:calc(12px + var(--mad-environment-height))}
html body:not(.builder-template-layout) .mad-toast-region[data-y-position="top"]{top:calc(24px + var(--mad-environment-height))}
html #madNotifyToasts{margin-top:var(--mad-environment-height)}
html .mad-wire-down{margin-top:var(--mad-environment-height)}
html .mad-page-container,html .mad-layout-dock .mad-page-container,html .bpage-header-wrapper{min-height:calc(100vh - 200px - var(--mad-environment-height))}
html body.mad-frameless:not(.mad-frameless-peek) [data-mad-frameless]{min-height:calc(100vh - 32px - var(--mad-environment-height))}
html .mad-kanban-board{max-height:var(--mad-kanban-max-h,calc(100vh - 220px - var(--mad-environment-height)))}
html .mad-ag-scroll{max-height:var(--mad-ag-height,calc(100vh - 240px - var(--mad-environment-height)))}
html .mad-mailbox{height:calc(100vh - 104px - var(--mad-environment-height))}
.ged-layout{height:calc(100vh - 100px - var(--mad-environment-height))!important}
html .mad-my-dashboards{height:calc(100vh - 132px - var(--mad-environment-height))}
html .mad-copilot-panel.maximized{top:calc(24px + var(--mad-environment-height))}
body[data-login-variant="4"] .panel-login{min-height:calc(100vh - var(--mad-environment-height))!important}
html body[data-login-variant="6"]{height:auto!important;min-height:calc(100svh - var(--mad-environment-height))}
html body[data-login-variant="6"] .container-login,html body[data-login-variant="6"] .container-login .panel-login{min-height:calc(100svh - var(--mad-environment-height))}
@media (min-width:761px){html .mad-help-nav,html .mad-help-toc{max-height:calc(100vh - 140px - var(--mad-environment-height))}}
@media (min-width:901px){html .mad-mail-layout{height:calc(100vh - 140px - var(--mad-environment-height))}}
@media (min-width:993px){
body.mad-layout-erp .container-header,body.mad-layout-erp .header-logo{top:var(--mad-environment-height)!important}
html body.mad-layout-erp.notch-sidebar-collapsed.notch-panel-flyout .container-submenu{top:calc(var(--erp-topbar-h) + var(--mad-environment-height))}
html body.mad-layout-erp.notch-sidebar-collapsed.notch-panel-flyout .notch-sidebar-toggle{top:calc(var(--erp-topbar-h) + 14px + var(--mad-environment-height))}
}
@media (max-width:992px){
html body.builder-template-layout .header-track{top:calc(56px + var(--mad-environment-height));max-height:calc(100dvh - 56px - var(--mad-environment-height))}
#builder-layout .master-menu-content{top:calc(56px + var(--mad-environment-height))!important}
.toggle-menu,.toggle-top-menu{top:var(--mad-environment-height)!important}
html #top-submenu.container-submenu{max-height:calc(100vh - var(--header-height)*2 - var(--mad-environment-height))}
}
@media (max-width:640px){
html .mad-modal{max-height:calc(100dvh - 32px - var(--mad-environment-height))}
html .mad-modal-overlay--top>.mad-modal{max-height:calc(100dvh - 16px - var(--mad-environment-height))}
html .mad-ag-scroll{max-height:var(--mad-ag-height,calc(100vh - 260px - var(--mad-environment-height)))}
}
@media (max-width:600px){html body:not(.builder-template-layout) .mad-toast-region[data-y-position="top"]{top:calc(16px + var(--mad-environment-height))}}
@media (max-width:480px){html .mad-flm-modal{max-height:calc(100vh - var(--mad-environment-height))}}
@media print{:root{--mad-environment-height:0px}.mad-environment-bar{display:none!important}}
CSS);

        return str_replace("\n", '', $css);
    }
}
