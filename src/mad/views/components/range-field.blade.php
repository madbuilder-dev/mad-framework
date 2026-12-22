@props(['labelGap' => '', 'labelColor' => '', 'labelSize' => '', 'labelWeight' => '', 'labelItalic' => false, 'width' => '', 'maxWidth' => '','label' => '', 'name' => '', 'value' => '', 'min' => 0,'max' => 100, 'step' => 1, 'suffix' => '', 'hint' => '', 'hintIcon' => false, 'error' => '', 'disabled' => false, 'attrs' => '', 'emptyAs' => 'null'])
@php // hint-icon: a ajuda vai para um ⓘ ao lado do rótulo (sai de baixo do campo).
    [$__hintTip, $hint] = \Mad\Support\FieldHint::split($hintIcon ?? false, $hint ?? '', $label ?? '');
@endphp
@php
    $disabled = !empty($disabled);
    // Registro > prop `value` (default do dev) — regra em \Mad\Support\MadFieldValue.
    $value = \Mad\Support\MadFieldValue::resolve((string)$name, $value ?? null);
    if ($name && strpos($attrs, 'mad:model') === false && strpos($attrs, 'data-mad-model') === false) {
        $attrs = 'mad:model.live="' . $name . '" ' . $attrs;
    }
    $value    = $value !== '' ? $value : 50;
    // O x-data é código JS: o valor entra só como número (inteiro, decimal,
    // negativo, como sempre); texto que não é número fica no padrão 50.
    $_num     = is_numeric(trim((string) $value)) ? trim((string) $value) + 0 : 50;
    $_jsValue = is_finite((float) $_num) ? json_encode($_num) : '50';
    $id = 'mad_' . $name . '_' . mt_rand(1000, 9999);
    $hasError = !empty($error);
    $alpineId = 'rv_' . preg_replace('/[^a-zA-Z0-9]/', '_', $id);
    $sfx      = \Mad\View\PhpLiteral::jsInAttr((string) $suffix);
    \Mad\Form\MadFormRegistry::register($name, 'range', [
        'label' => strip_tags($label),
        'emptyAs' => $emptyAs !== 'null' ? $emptyAs : '',
        'min'   => $min,
        'max'   => $max,
        'step'  => $step,
    ]);
@endphp
@php $_dimStyle = \Mad\Support\CssUnits::dim($width ?? '', $maxWidth ?? '', $labelGap ?? '') . \Mad\Support\CssUnits::labelStyle($labelColor ?? '', $labelSize ?? '', $labelWeight ?? '', $labelItalic ?? false); @endphp
{{-- Formulário em leitura (fw#498, fórum #394): rótulo e valor no lugar do controle. --}}
@php $__rm = \Mad\Form\ReadMode::mode($__env); @endphp
@if($__rm !== '')
{!! \Mad\Form\ReadMode::field($__rm, ['name' => $name, 'label' => $label, 'raw' => (string) $value, 'text' => trim((string) $value) === '' ? '' : trim(\Mad\Form\ReadMode::decimal((string) $value) . ' ' . $suffix), 'style' => $_dimStyle]) !!}
@else
<div class="mad-field" x-data="{ {{ $alpineId }}: {{ $_jsValue }} }" @if($_dimStyle) style="{{ $_dimStyle }}"@endif>
    @if($label)
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:2px;">
            <label class="mad-label" for="{{ $id }}" style="margin:0;">{!! $label !!}{!! \Mad\Support\FieldHint::icon($__hintTip) !!}</label>
            <span style="font-size:13px;font-weight:700;color:var(--mad-text);"
                  x-text="{{ $alpineId }} + {!! $sfx !!}"></span>
        </div>
    @else
        {!! \Mad\Support\FieldHint::iconLine($__hintTip) !!}
    @endif
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="range"
        class="mad-range"
        min="{{ $min }}"
        max="{{ $max }}"
        step="{{ $step }}"
        x-model="{{ $alpineId }}"
        @if($disabled) disabled @endif
        {!! $attrs !!}
    >
    <div style="display:flex;justify-content:space-between;margin-top:2px;">
        <span style="font-size:10px;color:var(--mad-text-subtle);">{{ $min }}{{ $suffix }}</span>
        <span style="font-size:10px;color:var(--mad-text-subtle);">{{ $max }}{{ $suffix }}</span>
    </div>
    {!! \Mad\Support\FieldHint::line($name, $hint, $hasError ? $error : null) !!}
</div>
@endif
