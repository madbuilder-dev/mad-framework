@php
    // header/footer escapam por default (texto vindo de banco = XSS armazenado
    // com {!! !!}). HTML intencional: passe um Htmlable/HtmlString.
    // `title` é apelido de `header` (o Studio grava `header`; Blade escrito à
    // mão e a doc antiga usavam `title`, que sumia sem aviso).
    $header = $header ?? ($title ?? null);
    $footer = $footer ?? null;
    // Ícone Lucide (ou `tabler:nome`) antes do título do cabeçalho (sem título, não aparece).
    $icon   = is_string($icon ?? null) && preg_match('/^(tabler:)?[a-z0-9-]+$/', trim($icon)) ? trim($icon) : '';
    // Cor do ícone e do título do cabeçalho (fórum #615): `icon-color` e
    // `title-color`, só cor que o CssUnits aceita (hex, rgb/hsl, var, nome).
    // Viram --mad-card-* no style do cabeçalho; sem nenhuma, o HTML sai igual.
    $__cardTitleColor = \Mad\Support\CssUnits::color($titleColor ?? null);
    $__cardIconColor  = $icon !== '' ? \Mad\Support\CssUnits::color($iconColor ?? null) : '';
    $__cardHeadStyle  = ($__cardTitleColor !== '' ? '--mad-card-title-color:' . $__cardTitleColor . ';' : '')
        . ($__cardIconColor !== '' ? '--mad-card-icon-color:' . $__cardIconColor . ';' : '');
    $class  = $class  ?? '';
    $style  = $style  ?? '';
    // visible-when (fórum #335): o compilador manda `x-mad-when:visible` aqui,
    // como na Seção. Sem condição, o HTML não muda.
    $attrs  = $attrs  ?? '';
    $__cardEsc = function ($v) {
        return $v instanceof \Illuminate\Contracts\Support\Htmlable ? $v->toHtml() : e($v);
    };
@endphp

<div class="mad-card {{ $class }}" @if($style) style="{{ $style }}" @endif{!! $attrs !== '' ? ' ' . $attrs : '' !!}>
    @if($header)
        @if($icon !== '')
            <div class="mad-card-header"@if($__cardHeadStyle !== '') style="{{ $__cardHeadStyle }}"@endif><span class="mad-card-heading"><i data-lucide="{{ $icon }}" aria-hidden="true"></i>{!! $__cardEsc($header) !!}</span></div>
        @else
            <div class="mad-card-header"@if($__cardHeadStyle !== '') style="{{ $__cardHeadStyle }}"@endif>{!! $__cardEsc($header) !!}</div>
        @endif
    @endif

    <div class="mad-card-content">
        {!! $slot !!}
    </div>

    @if($footer)
        <div class="mad-card-footer">{!! $__cardEsc($footer) !!}</div>
    @endif
</div>
