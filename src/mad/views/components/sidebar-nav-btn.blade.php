@php
    $name     = $name     ?? '';
    $icon     = $icon     ?? '';
    $title    = $title    ?? '';
    $class    = $class    ?? '';
    $attrs    = $attrs    ?? '';
    $hasPanel = !empty($name);
@endphp
<button
    type="button"
    class="mad-sidebar-nav-btn {{ $class }}"
    @if($hasPanel)
        :class="activePanel === {!! \Mad\View\PhpLiteral::jsInAttr((string) $name) !!} ? 'active' : ''"
        @click="activePanel = (activePanel === {!! \Mad\View\PhpLiteral::jsInAttr((string) $name) !!}) ? '' : {!! \Mad\View\PhpLiteral::jsInAttr((string) $name) !!}"
    @endif
    @if($title) title="{{ $title }}"{!! \Mad\Support\MadTip::attr($madTipHtml ?? '') !!} @endif
    {!! $attrs !!}
>
    @if($icon)
        <i data-lucide="{{ $icon }}" style="width:18px;height:18px;"></i>
    @endif
</button>
