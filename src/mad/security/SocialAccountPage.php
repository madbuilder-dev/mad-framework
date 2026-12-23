<?php

namespace Mad\Security;

use Mad\I18n\MadLang;
use Mad\Support\MadFramework;

/**
 * As telas da ligação entre a conta e o login com Google ou Microsoft.
 *
 * Página própria do pacote, com o tema do login: não depende da tela de login,
 * que cada app copia e altera. Formulário comum, sem JavaScript.
 *
 * O e-mail e o nome das chaves foram digitados por alguém: tudo sai escapado.
 */
final class SocialAccountPage
{
    /** Nome do campo que diz o que o botão faz. */
    public const FIELD = 'mad_account_step';

    /**
     * @param array{step: string, provider: string, email: string, error?: string, keys?: list<array<string, mixed>>, mail?: bool} $view
     */
    public static function render(array $view, string $action): string
    {
        $vars = ['provider' => $view['provider'], 'email' => $view['email']];

        [$title, $body] = match ($view['step']) {
            'reset' => [self::t('reset_title'), self::text('reset_text', $vars) . self::form($action, self::button('reset', 'proceed') . self::link('back', 'back'))],
            'mail'  => [self::t('mail_title'), ($view['mail'] ?? false)
                ? self::text('mail_text', $vars) . self::form($action, self::button('mail', 'mail_send') . self::link('back', 'back'))
                : self::text('mail_none', $vars) . self::form($action, self::button('back', 'back') . self::link('cancel', 'cancel'))],
            'sent'  => [self::t('mail_title'), self::text('mail_sent', $vars) . '<a class="msl-btn msl-primary" href="' . self::e($action) . '">' . self::e(self::t('mail_done')) . '</a>'],
            'keys'  => [self::t('keys_title'), self::text('keys_text', $vars) . self::keys($view['keys'] ?? [])
                . self::form($action, '<div class="msl-pair">' . self::button('keep', 'keys_keep', false) . self::button('remove', 'keys_remove', false) . '</div>' . self::link('cancel', 'cancel'))],
            default => [self::t('title', $vars), self::text('intro', $vars) . self::passwordForm($action)],
        };

        $error = (string) ($view['error'] ?? '');
        $alert = $error === '' ? '' : '<p class="msl-error" role="alert">' . self::e($error) . '</p>';

        return self::layout($title, $alert . $body);
    }

    private static function passwordForm(string $action): string
    {
        $field = '<label class="msl-label" for="msl-password">' . self::e(self::t('password')) . '</label>'
            . '<input class="msl-input" id="msl-password" type="password" name="password" autocomplete="current-password" required autofocus>';

        return self::form($action, $field . self::button('password', 'submit'))
            . self::form($action, self::link('forgot', 'forgot') . self::link('cancel', 'cancel'));
    }

    private static function form(string $action, string $inside): string
    {
        return '<form method="post" action="' . self::e($action) . '"><input type="hidden" name="_token" value="' . self::e((string) session()->token()) . '">'
            . $inside . '</form>';
    }

    private static function button(string $step, string $text, bool $primary = true): string
    {
        return '<button type="submit" class="msl-btn' . ($primary ? ' msl-primary' : '') . '" name="' . self::FIELD . '" value="' . $step . '">' . self::e(self::t($text)) . '</button>';
    }

    private static function link(string $step, string $text): string
    {
        return '<button type="submit" class="msl-link" name="' . self::FIELD . '" value="' . $step . '" formnovalidate>' . self::e(self::t($text)) . '</button>';
    }

    /** @param list<array<string, mixed>> $keys */
    private static function keys(array $keys): string
    {
        $rows = '';
        foreach ($keys as $k) {
            $api  = $k['type'] === 'api';
            $name = self::t($api ? 'key_api' : 'key_mcp');
            $own  = trim((string) $k['name']);
            $rows .= '<li><strong>' . self::e($own !== '' ? $own : $name) . '</strong>'
                . '<span>' . self::e(($own !== '' ? $name . ' ' : '') . (string) $k['prefix']) . '…</span>'
                . '<span>' . self::e(self::t('key_created')) . ': ' . self::e(self::date((string) $k['created_at'])) . '</span>'
                . '<span>' . self::e(self::t('key_used')) . ': '
                . self::e($api ? ($k['last_used_at'] !== '' ? self::date((string) $k['last_used_at']) : self::t('key_unused')) : self::t('key_untracked')) . '</span></li>';
        }

        return '<ul class="msl-keys" tabindex="0" aria-label="' . self::e(self::t('keys_title')) . '">' . $rows . '</ul>';
    }

    private static function date(string $value): string
    {
        $time = strtotime($value);
        if ($value === '' || $time === false) {
            return '-';
        }

        return date(str_starts_with(MadLang::getLocale(), 'en') ? 'Y-m-d H:i' : 'd/m/Y H:i', $time);
    }

    private static function text(string $key, array $vars): string
    {
        return '<p class="msl-text">' . self::e(self::t($key, $vars)) . '</p>';
    }

    public static function t(string $key, array $vars = []): string
    {
        return MadLang::t('mad.social_link.' . $key, $vars);
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** O que a tela de login do app usa de tema, título e ícone; sem ela, o visual básico. */
    private static function theme(): array
    {
        try {
            return class_exists('ShellViewModel') ? (array) \ShellViewModel::forLogin() : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private static function layout(string $title, string $body): string
    {
        $v     = self::theme();
        $base  = self::e(rtrim(url('/'), '/') . '/');
        $app   = self::e((string) ($v['brandName'] ?? config('app.name', '')));
        $theme = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($v['madThemeInitial'] ?? ''));
        $ver   = self::e((string) ($v['madThemeInitialVersion'] ?? ''));
        $mode  = in_array($v['madThemeInitialMode'] ?? '', ['light', 'dark'], true) ? $v['madThemeInitialMode'] : 'auto';
        $css   = self::e(MadFramework::asset('app/lib/include/builder/ui/mad-ui.css'));
        $link  = $theme !== '' ? '<link rel="stylesheet" href="app/templates/theme-notch/themes/' . $theme . '.css' . $ver . '">' : '';
        $icon  = ($v['faviconHref'] ?? '') !== '' ? '<link rel="shortcut icon" href="' . self::e((string) $v['faviconHref']) . '">' : '';
        $lang  = self::e(MadLang::getLocale());
        $head  = self::e($title);
        $style = self::STYLE;
        $dark  = self::DARK;
        $fw    = self::e(MadFramework::version());

        return <<<HTML
<!DOCTYPE html>
<html lang="{$lang}" translate="no" data-mad-theme-mode="{$mode}">
<head>
<meta charset="utf-8">
<base href="{$base}">
<title>{$head} - {$app}</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
{$icon}
<link rel="stylesheet" href="{$css}">
<link rel="stylesheet" href="app/templates/theme-notch/css/notch-dark.css?fwver={$fw}">
{$link}
<script>{$dark}</script>
<style>{$style}</style>
</head>
<body class="msl-body">
<main class="msl-card">
<p class="msl-app">{$app}</p>
<h1 class="msl-title">{$head}</h1>
{$body}
</main>
</body>
</html>
HTML;
    }

    /** A mesma escolha de claro/escuro da tela de login. */
    private const DARK = "(function(){var d=document.documentElement,m=d.getAttribute('data-mad-theme-mode');if(m!=='light'&&m!=='dark')return;var s=null;try{s=localStorage.getItem('notch-dark-mode')}catch(e){}if(((s==='dark'||s==='light')?s:m)==='dark')d.setAttribute('data-theme','dark')})();";

    private const STYLE = <<<'CSS'
.msl-body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px 16px;box-sizing:border-box;background:var(--mad-bg-subtle,var(--mad-bg-muted,#f4f4f5));color:var(--mad-text,#18181b);font:15px/1.55 var(--mad-font-sans,Geist,system-ui,-apple-system,"Segoe UI",sans-serif)}
.msl-card{width:100%;max-width:440px;box-sizing:border-box;padding:32px;background:var(--mad-bg,#fff);border:1px solid var(--mad-border,#e4e4e7);border-radius:var(--mad-radius-lg,12px)}
.msl-app{margin:0 0 20px;font-size:13px;color:var(--mad-text-muted,#52525b);overflow-wrap:anywhere}
.msl-title{margin:0 0 8px;font-size:22px;line-height:1.3;font-weight:600;color:inherit;text-wrap:balance}
.msl-text{margin:0 0 20px;color:var(--mad-text-muted,#52525b);overflow-wrap:anywhere}
.msl-error{margin:0 0 16px;padding:10px 12px;border-radius:var(--mad-radius,8px);border:1px solid var(--mad-danger,#dc2626);color:var(--mad-text,#18181b);background:color-mix(in srgb,var(--mad-danger,#dc2626) 10%,transparent)}
.msl-card form{display:flex;flex-direction:column;gap:8px;margin:0}
.msl-card form+form{margin-top:12px}
.msl-label{font-size:14px;font-weight:500}
.msl-input{height:44px;padding:0 12px;margin-bottom:8px;box-sizing:border-box;width:100%;font:inherit;color:inherit;background:var(--mad-bg,#fff);border:1px solid var(--mad-border-strong,var(--mad-border,#d4d4d8));border-radius:var(--mad-radius,8px)}
.msl-btn{min-height:44px;padding:8px 16px;font:inherit;font-weight:500;cursor:pointer;color:var(--mad-text,#18181b);background:var(--mad-bg,#fff);border:1px solid var(--mad-border-strong,var(--mad-border,#d4d4d8));border-radius:var(--mad-radius,8px)}
.msl-card a.msl-btn{display:flex;align-items:center;justify-content:center;box-sizing:border-box;text-decoration:none}
.msl-card .msl-primary{color:var(--mad-primary-fg,#fff);background:var(--mad-primary,#18181b);border-color:var(--mad-primary,#18181b)}
.msl-link{min-height:40px;padding:4px 8px;font:inherit;font-size:14px;cursor:pointer;color:var(--mad-text,#18181b);background:none;border:0;text-decoration:underline;text-underline-offset:3px}
.msl-input:focus-visible,.msl-btn:focus-visible,.msl-link:focus-visible,.msl-keys:focus-visible{outline:2px solid var(--mad-primary-ink,var(--mad-primary,#18181b));outline-offset:2px}
.msl-pair{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.msl-keys{list-style:none;margin:0 0 20px;padding:0;max-height:300px;overflow:auto;border:1px solid var(--mad-border,#e4e4e7);border-radius:var(--mad-radius,8px)}
.msl-keys li{display:flex;flex-direction:column;padding:10px 12px;font-size:13px;color:var(--mad-text-muted,#52525b);overflow-wrap:anywhere}
.msl-keys li+li{border-top:1px solid var(--mad-border,#e4e4e7)}
.msl-keys strong{font-size:14px;font-weight:500;color:var(--mad-text,#18181b)}
@media(max-width:480px){.msl-body{align-items:flex-start}.msl-card{padding:24px 20px}}
CSS;
}
