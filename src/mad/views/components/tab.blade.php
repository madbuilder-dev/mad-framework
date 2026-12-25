@php
    $name     = $name     ?? '';
    $icon     = $icon     ?? '';
    $title    = $title    ?? '';
    $class    = $class    ?? '';
    $disabled = $disabled ?? false;
    $_isHidden = $name && \Mad\Component\MadRenderContext::isHidden($name, 'tab');
    // O texto da aba nomeia, no aviso das marcas mudadas por fora, o checklist
    // sem rótulo que estiver no painel dela.
    \Mad\Component\MadRenderContext::tabRendered((string) $name, (string) ($slot ?? ''));
    $_nameJs = \Mad\View\PhpLiteral::jsInAttr((string) $name);
    // Chave do id (aba ↔ painel, #576): id de HTML não aceita espaço.
    $_ariaKey = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $name);
    // Rótulo (fórum #605): o texto da aba vai num <span class="mad-tab-label">,
    // que na variante vertical quebra em até 2 linhas e termina em "…". Só o
    // texto do começo entra: marcação escrita depois dele (contador, selo)
    // fica ao lado, fora do corte. Na horizontal o span não muda nada.
    $_slot  = (string) ($slot ?? '');
    $_cut   = strpos($_slot, '<');
    $_label = $_cut === false ? $_slot : substr($_slot, 0, $_cut);
    $_rest  = $_cut === false ? '' : substr($_slot, $_cut);
    if (trim($_label) === '') {
        $_label = '';
        $_rest  = $_slot;
    }
@endphp
<button
    type="button"
    role="tab"
    class="mad-tab {{ $class }}{{ $_isHidden ? ' mad-hidden' : '' }}"
    @if($name) data-mad-tab="{{ $name }}" @endif
    :id="$id('mad-tab', '{{ $_ariaKey }}')"
    :aria-controls="$id('mad-tab-panel', '{{ $_ariaKey }}')"
    @if($title) title="{{ $title }}"{!! \Mad\Support\MadTip::attr($madTipHtml ?? '') !!} @endif
    :class="activeTab === {!! $_nameJs !!} ? 'mad-tab-active' : ''"
    @if(!$disabled) @click="activeTab = {!! $_nameJs !!}" @endif
    :aria-selected="activeTab === {!! $_nameJs !!}"
    @if($disabled) disabled @endif
>
    @if($icon)
        <i data-lucide="{{ $icon }}" style="width:14px;height:14px;flex-shrink:0;"></i>
    @endif
    @if($_label !== '')<span class="mad-tab-label">{!! trim($_label) !!}</span>@endif{!! $_rest !!}
</button>
