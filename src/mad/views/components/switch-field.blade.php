@props(['labelGap' => '', 'labelColor' => '', 'labelSize' => '', 'labelWeight' => '', 'labelItalic' => false, 'width' => '', 'maxWidth' => '', 'label' => '', 'description' => '', 'hint' => '', 'hintIcon' => false, 'error' => '', 'name' => '', 'value' => '', 'checked' => false, 'required' => false,'disabled' => false, 'readonly' => false, 'attrs' => '', 'style' => '', 'valueOn' => '1', 'valueOff' => '0', 'variant' => '', 'size' => '', 'labelPosition' => ''])
@php // hint-icon: a ajuda vai para um ⓘ ao lado do rótulo (sai de baixo do campo).
    [$__hintTip, $hint] = \Mad\Support\FieldHint::split($hintIcon ?? false, $hint ?? '', $label ?? '');
@endphp
@php
    $required = !empty($required);
    $disabled = !empty($disabled);
    $readonly = !empty($readonly);
    $valueOn  = (string) ($valueOn ?? '1');
    $valueOff = (string) ($valueOff ?? '0');
    $variant  = is_string($variant) ? trim($variant) : '';
    $size     = is_string($size)    ? trim($size)    : '';
    $_isHidden   = $name && \Mad\Component\MadRenderContext::isHidden($name);
    $_isReadonly = $readonly || ($name && \Mad\Component\MadRenderContext::isReadonly($name));
    if ($name && strpos($attrs, 'mad:model') === false && strpos($attrs, 'data-mad-model') === false) {
        // Compara contra valueOn (suporta dual-value: 'A'/'I', etc).
        // Registro > props `checked`/`value` (default do dev) — regra em
        // \Mad\Support\MadFieldValue. Sem coluna no contexto o campo caía
        // sempre em false e não havia como ligar por default pela tag.
        $_default = !empty($checked) ? (string) $valueOn : (isset($value) ? $value : '');
        // O navegador devolve o switch como 1/0 qualquer que seja o value-on:
        // num redesenho da tela (ação que pede o HTML inteiro), o 'Y' que abriu
        // ligado já voltou como '1'. Mesma regra do servidor ao gravar
        // (MadFormRegistry::_resolveBooleanValue): valor igual ao value-on ou
        // ao value-off decide; senão 1/true/on é ligado.
        $_raw  = \Mad\Support\MadFieldValue::resolve($name, $_default);
        $_sraw = is_bool($_raw) ? ($_raw ? '1' : '0') : (string) $_raw;
        $isChecked = $_sraw === (string) $valueOn
            || ($_sraw !== (string) $valueOff && in_array(strtolower($_sraw), ['1', 'true', 'on'], true));
        $madModelAttr = 'mad:model="' . $name . '"' . ($isChecked ? ' checked' : '');
        // Prepend mad:model/checked preservando qualquer atributo passado pelo caller
        // (ex: @change, x-on:click) — antes sobrescreviamos $attrs aqui, o que
        // descartava handlers Alpine fornecidos via prop :attrs.
        $attrs = trim($madModelAttr . ' ' . $attrs);
    }
    $hasError = !empty($error);
    $reqStar  = $required ? ' <span class="mad-required">*</span>' : '';
    $toggleClass = 'mad-toggle';
    if ($variant) { $toggleClass .= ' mad-toggle--' . $variant; }
    if ($size)    { $toggleClass .= ' mad-toggle--' . $size; }
    $rowClass = 'mad-switch-row';
    if ($description) { $rowClass .= ' mad-switch-card'; }
    // label-position="right": chave primeiro, texto colado depois (como no
    // checkbox). label-position="top": texto acima e chave abaixo, como o label
    // dos outros campos (fórum #266). Qualquer outro valor mantém o layout
    // publicado: texto à esquerda e chave na ponta direita da coluna.
    $_labelPos = is_string($labelPosition) ? strtolower(trim($labelPosition)) : '';
    if ($_labelPos === 'right') {
        $rowClass .= ' mad-switch-row--label-right';
    } elseif ($_labelPos === 'top') {
        $rowClass .= ' mad-switch-row--label-top';
    }
    // readonly via prop ou contexto: pointer-events:none + opacity .75 no field todo
    // (mantem name + value postando; impede toggle pelo usuario)
    \Mad\Form\MadFormRegistry::register($name, 'switch', [
        'label'     => strip_tags($label),
        'required'  => $required,
        'value_on'  => $valueOn,
        'value_off' => $valueOff,
    ]);
@endphp
@php $_dimStyle = \Mad\Support\CssUnits::dim($width ?? '', $maxWidth ?? '', $labelGap ?? '') . \Mad\Support\CssUnits::labelStyle($labelColor ?? '', $labelSize ?? '', $labelWeight ?? '', $labelItalic ?? false); @endphp
{{-- Formulário em leitura (fw#498): rótulo e valor no lugar do controle. --}}
@php $__rm = \Mad\Form\ReadMode::mode($__env); @endphp
@if($__rm !== '')
{!! \Mad\Form\ReadMode::field($__rm, ['name' => $name, 'label' => $label, 'bool' => true, 'on' => ($__on = isset($isChecked) ? $isChecked : !empty($checked)), 'raw' => $__on ? (string) $valueOn : (string) $valueOff, 'hidden' => $_isHidden, 'style' => $_dimStyle]) !!}
@else
<div class="mad-field{{ $_isHidden ? ' mad-hidden' : '' }}{{ $_isReadonly ? ' mad-readonly' : '' }}" @if($name) data-mad-field="{{ $name }}" @endif @if($style || $_dimStyle) style="{{ $style }}{{ $_dimStyle }}" @endif>
    <div class="{{ $rowClass }}">
        <div class="mad-switch-text">
            @if($label)
                <div class="mad-label" style="margin-bottom:0;">{!! $label !!}{!! $reqStar !!}{!! \Mad\Support\FieldHint::icon($__hintTip) !!}</div>
            @else
                {!! \Mad\Support\FieldHint::iconLine($__hintTip, $reqStar) !!}
            @endif
            @if($description)
                <div class="mad-switch-desc">{!! $description !!}</div>
            @endif
        </div>
        <div class="mad-toggle-wrap">
            <label class="{{ $toggleClass }}">
                <input type="checkbox" name="{{ $name }}" value="{{ $valueOn }}"
                    data-value-on="{{ $valueOn }}" data-value-off="{{ $valueOff }}"
                    @if($disabled) disabled @endif
                    {!! $attrs !!}>
                <span class="mad-toggle-track"></span>
            </label>
        </div>
    </div>
    {!! \Mad\Support\FieldHint::line($name, $hint, $hasError ? $error : null) !!}
</div>
@endif
