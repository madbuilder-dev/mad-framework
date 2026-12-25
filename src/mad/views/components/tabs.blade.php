@php
    $variant = $variant ?? 'default';   // default | underline | vertical
    $default = $default ?? '';          // name of the initially active tab
    $class   = $class   ?? '';
    $style   = $style   ?? '';
    // wrap: abas quebram linha em vez de rolar (tela larga com muitas abas).
    $wrap    = filter_var($wrap ?? false, FILTER_VALIDATE_BOOLEAN) || ($wrap ?? null) === '';
    // "Visível para" (#346): a aba inicial pode ter sido tirada no servidor
    // para este usuário — começa então pela primeira que ficou.
    if ($default !== '' && ! str_contains((string) ($slot ?? ''), 'data-mad-tab="' . e($default) . '"')
        && preg_match('/data-mad-tab="([^"]*)"/', (string) ($slot ?? ''), $_firstTab)) {
        $default = html_entity_decode($_firstTab[1], ENT_QUOTES);
    }
    $variantClass = match($variant) {
        'underline' => ' mad-tabs-underline',
        'vertical'  => ' mad-tabs-vertical',
        default     => '',
    };
    // list-width (fórum #632): largura da coluna das abas na vertical, em px.
    // Só inteiro entra no CSS (fora de 120–480 vai para o limite); vazio ou
    // inválido, nada sai e a coluna fica nos 220px do mad-ui.css. No celular as
    // abas empilham e a largura não conta.
    $_listWidth = $variant === 'vertical' ? \Mad\Support\CssUnits::intPx($listWidth ?? null, 120, 480) : '';
    if ($_listWidth !== '') {
        $style = '--mad-tabs-list-width:' . $_listWidth . ';' . $style;
    }
@endphp
{{-- x-id: escopo dos ids que ligam aba e painel (aria-controls/aria-labelledby,
     #576) — o mesmo `name` em dois grupos da tela não colide.
     data-mad-tabs-default: a aba inicial que o SERVIDOR pediu. No redesenho
     da tela o navegador mantém a aba em que o usuário estava (Mad.restoreUiState)
     — a menos que o servidor tenha mudado este default: aí vale o novo. --}}
<div class="mad-tabs{{ $variantClass }}{{ $wrap ? ' mad-tabs-wrap' : '' }} {{ $class }}" @if($style) style="{{ $style }}" @endif
     data-mad-tabs-default="{{ $default }}"
     x-data="{ activeTab: {!! \Mad\View\PhpLiteral::jsInAttr((string) $default) !!} }"
     x-id="['mad-tab', 'mad-tab-panel']">
    {!! $slot !!}
</div>
