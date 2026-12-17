@props(['autocomplete' => null,  'labelGap' => '', 'labelColor' => '', 'labelSize' => '', 'labelWeight' => '', 'labelItalic' => false, 'inputBg' => '', 'inputColor' => '', 'inputWeight' => '', 'inputItalic' => false, 'inputBorderColor' => '', 'inputBorderWidth' => '', 'inputBorderSides' => '', 'width' => '', 'maxWidth' => '','label' => '', 'name' => '', 'value' => '', 'prefix' => '', 'suffix' => '', 'placeholder' => null,'decimals' => 2, 'min' => '', 'max' => '', 'hint' => '', 'hintIcon' => false, 'error' => '', 'required' => false, 'disabled' => false, 'readonly' => false, 'attrs' => '', 'emptyAs' => 'null', 'fillDirection' => '', 'align' => ''])
@php // hint-icon: a ajuda vai para um ⓘ ao lado do rótulo (sai de baixo do campo).
    [$__hintTip, $hint] = \Mad\Support\FieldHint::split($hintIcon ?? false, $hint ?? '', $label ?? '');
@endphp
@php
    $required  = !empty($required);
    $disabled  = !empty($disabled);
    $readonly  = !empty($readonly);
    $decimals  = (int)$decimals;
    // Placeholder padrão no separador decimal do idioma ("0,00" / "0.00").
    $placeholder = $placeholder ?? ('0' . \Mad\Support\ValueFormatter::separators()[0] . '00');

    // Valor inicial: registro (MadWire) > prop `value` (default do dev).
    // Sem nenhum dos dois o campo abre VAZIO: antes o NULL do registro virava
    // 0.0, o campo abria "0,00" e salvar sem mexer gravava 0 (fw#201).
    $_rawStr  = \Mad\Support\MadFieldValue::resolve((string)$name, $value ?? null);
    $rawValue = is_numeric($_rawStr) ? (float)$_rawStr : null;

    $id = 'mad_' . $name . '_' . mt_rand(1000, 9999);
    $hasError  = !empty($error);
    $reqStar   = $required ? ' <span class="mad-required">*</span>' : '';
    $hasPrefix = !empty($prefix);
    $hasSuffix = !empty($suffix);
    // `align` alinha o valor digitado (default: esquerda). Valor fora da lista é ignorado.
    $alignCls  = \Mad\Support\CssUnits::alignClass($align);

    // `fill-direction="right"`: máscara durante a digitação, como a edição
    // inline ("12345" = 123,45; fórum #255). Usa o madMoneyField, sem símbolo.
    // Sem a prop (ou "left"), o campo fica como sempre foi: digita o número e
    // formata ao sair ("10" = 10,00). Trocar o padrão gravaria 0,10 no lugar
    // de 10,00 em todo app publicado.
    $fillRight = strtolower((string)$fillDirection) === 'right';
    // Sem a máscara o campo aceita negativo, a não ser que o `min` proíba.
    $allowNegative = !($min !== '' && $min !== null && (float)$min >= 0);

    $alpineCfg = json_encode(array_filter([
        'decimals' => $decimals,
        'value'    => $rawValue,
        'min'      => $min !== '' ? (float)$min : null,
        'max'      => $max !== '' ? (float)$max : null,
        'fillDirection' => $fillRight ? 'right' : null,
        'allowNegative' => $fillRight ? $allowNegative : null,
    ], fn($v) => $v !== null));

    \Mad\Form\MadFormRegistry::register($name, 'numeric', [
        'label'    => strip_tags($label),
        'required' => $required,
        'emptyAs'  => $emptyAs !== 'null' ? $emptyAs : '',
        'min'      => $min,
        'max'      => $max,
        'decimals' => $decimals,
    ]);
@endphp
@php $_dimStyle = \Mad\Support\CssUnits::dim($width ?? '', $maxWidth ?? '', $labelGap ?? '') . \Mad\Support\CssUnits::labelStyle($labelColor ?? '', $labelSize ?? '', $labelWeight ?? '', $labelItalic ?? false) . \Mad\Support\CssUnits::inputStyle($inputBg ?? '', $inputColor ?? '', $inputWeight ?? '', $inputItalic ?? false, $inputBorderColor ?? '', $inputBorderWidth ?? '', $inputBorderSides ?? ''); @endphp
{{-- Formulário em leitura (fw#498, fórum #394): rótulo e valor no lugar do controle. --}}
@php $__rm = \Mad\Form\ReadMode::mode($__env); @endphp
@if($__rm !== '')
{!! \Mad\Form\ReadMode::field($__rm, ['name' => $name, 'label' => $label, 'raw' => (string) $_rawStr, 'text' => \Mad\Form\ReadMode::numeric((string) $_rawStr, $decimals, (string) $prefix, (string) $suffix), 'style' => $_dimStyle]) !!}
@else
<div class="mad-field" x-data="{{ $fillRight ? 'madMoneyField' : 'madNumericField' }}({{ $alpineCfg }})"@if($_dimStyle) style="{{ $_dimStyle }}"@endif>
    @if($label)
        <label class="mad-label" for="{{ $id }}">{!! $label !!}{!! $reqStar !!}{!! \Mad\Support\FieldHint::icon($__hintTip) !!}</label>
    @else
        {!! \Mad\Support\FieldHint::iconLine($__hintTip, $reqStar) !!}
    @endif
    <div class="mad-input-group">
        @if($hasPrefix)
            <span class="mad-input-addon">{{ $prefix }}</span>
        @endif
        <input
            id="{{ $id }}"
            type="text"
            inputmode="{{ $fillRight ? ($allowNegative ? 'text' : 'numeric') : 'decimal' }}"
            class="mad-input{{ $alignCls }}{{ $hasError ? ' mad-input-error' : '' }}"
            placeholder="{{ $placeholder }}"
            x-ref="input"
            @if($fillRight)
            :value="display"
            @input="_onInput($event)"
            @keydown="_onKeydown($event)"
            @paste="_onPaste($event)"
            @blur="_onBlur()"
            @focus="madSelectOnFocus($event)"
            @else
            @focus="onFocus($event)"
            @blur="onBlur($event)"
            @endif
            @keydown.enter="$event.target.blur()"
            @if($required) required @endif
            @if($disabled) disabled @endif
            @if($readonly) readonly @endif
            {!! \Mad\Support\FieldAutocomplete::attr($autocomplete ?? null, (string) $attrs) !!}{!! $attrs !!}
        >
        @if($hasSuffix)
            <span class="mad-input-addon mad-input-addon-r">{{ $suffix }}</span>
        @endif
    </div>
    {{-- Hidden input com o valor numérico cru para submit/mad:model --}}
    <input type="hidden" name="{{ $name }}" :value="rawValue" mad:model="{{ $name }}">
    {!! \Mad\Support\FieldHint::line($name, $hint, $hasError ? $error : null) !!}
</div>
@endif
