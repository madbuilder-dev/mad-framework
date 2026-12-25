@props([ 'labelGap' => '', 'labelColor' => '', 'labelSize' => '', 'labelWeight' => '', 'labelItalic' => false, 'inputBg' => '', 'inputColor' => '', 'inputWeight' => '', 'inputItalic' => false, 'inputBorderColor' => '', 'inputBorderWidth' => '', 'inputBorderSides' => '', 'align' => '', 'width' => '', 'maxWidth' => '',
    'label' => '',
    'name' => '',
    'value' => '',
    'min' => '',
    'max' => '',
    'hint' => '', 'hintIcon' => false,
    'error' => '',
    'required' => false,
    'disabled' => false,
    'readonly' => false,
    'attrs' => '',
    'display_mask' => '',
    'database_mask' => 'yyyy-mm-dd hh:ii',
    'opens' => 'left',
    // Dia da semana junto da data quando o campo não está em edição (fórum
    // #293): `short` → "Ter, 24/03/2026", `long` → "Terça-feira, 24/03/2026".
    // Vazio = como sempre. A digitação e o valor gravado não mudam.
    'weekday' => '',
    // "Mostrar só a hora" (fórum #631): fora da edição o campo mostra "14:30"
    // em vez de "24/03/2026 14:30". Ao clicar para editar aparecem a data e a
    // hora; a digitação e o valor gravado não mudam. Vence o `weekday`.
    'displayTimeOnly' => false,
    // "Esconder o formato quando vazio" (fórum #421): o campo editável e vazio
    // fica em branco; o formato (dd/mm/aaaa) aparece ao focar e ao digitar.
    // Sem a opção, o HTML é o de sempre.
    'hideEmptyFormat' => false,
])
@php
    // Atributo em kebab-case chega ao template em camelCase (o compiler MAD
    // converte `-` -> camel). A leitura aceita as duas formas; sem isto o valor
    // escrito na tag era descartado em silencio e valia sempre o default.
    // Sem máscara na tag, vale a do idioma do app (inglês = mm/dd/yyyy hh:ii).
    $display_mask  = ($displayMask ?? $display_mask) ?: \Mad\Support\DateMask::datetime();
    $database_mask = $databaseMask ?? $database_mask;

    $required = !empty($required);
    $disabled = !empty($disabled);
    $readonly = !empty($readonly);

    // Registro > prop `value` (default do dev) — regra em \Mad\Support\MadFieldValue.
    // O `!isset($value)` de antes invertia isso: `value=` na tag ganhava do banco.
    $value = \Mad\Support\MadFieldValue::resolve((string)$name, $value ?? null);
    if ($name && strpos($attrs, 'mad:model') === false && strpos($attrs, 'data-mad-model') === false) {
        $attrs = 'mad:model="' . $name . '" ' . $attrs;
    }

    // Converte mascara para formato PHP date(). mm = mes, MM = minuto (db), ii = minuto (picker).
    $maskToPhp = function ($mask) {
        return strtr($mask, [
            'yyyy' => 'Y', 'yy' => 'y',
            'mm' => 'm', 'MM' => 'i',
            'dd' => 'd',
            'hh' => 'H', 'HH' => 'H',
            'ii' => 'i',
            'ss' => 's', 'SS' => 's',
        ]);
    };

    $rawDbValue = (string) $value;
    if ($value !== '') {
        $dt = \DateTime::createFromFormat($maskToPhp($database_mask), $value);
        if (!$dt) {
            // Valor já no formato da tela: é o que o formulário guarda depois de
            // uma ação (o mad:model devolve o texto digitado).
            $dt = \DateTime::createFromFormat($maskToPhp($display_mask), $value);
        }
        if (!$dt && str_starts_with($display_mask, 'dd/mm') && \Mad\Form\MadFormRegistry::isDisplayDate($value)) {
            // Texto da tela com hora ou segundos a mais que a máscara: o strtotime()
            // abaixo leria n/n/n como mês/dia/ano e trocaria dia e mês (fw#273).
            $dt = \Mad\Form\MadForm::parseDate($value) ?? false;
        }
        if (!$dt) {
            $ts = strtotime($value);
            if ($ts) { $dt = (new \DateTime())->setTimestamp($ts); }
        }
        if ($dt) { $value = $dt->format($maskToPhp($display_mask)); }
    }

    $id = 'mad_' . $name . '_' . mt_rand(1000, 9999);

    $weekdayLabels = \Mad\Support\ValueFormatter::weekdayLabels(match (strtolower(trim((string) $weekday))) {
        'short', 'abbr', 'abreviado' => 'short',
        'long', 'full', 'extenso'    => 'long',
        default                      => '',
    });
    // `display-time-only`: a hora na máscara do campo (`hh:ii` ou `hh:ii:ss`);
    // '' = desligado, ou máscara sem hora. Só a hora: o dia da semana não entra.
    $timeOnlyMask = filter_var($displayTimeOnly ?? ($display_time_only ?? false), FILTER_VALIDATE_BOOLEAN)
        ? \Mad\Support\DateMask::timePart($display_mask)
        : '';
    if ($timeOnlyMask !== '') $weekdayLabels = [];
    // Uma camada por cima do input mostra o texto de fora da edição.
    $hasDisplayLayer = $weekdayLabels || $timeOnlyMask !== '';
    // Texto da leitura (formulário em modo leitura): "Ter, 24/03/2026" ou "14:30".
    $displayText = ($weekdayLabels && $value !== '' && !empty($dt))
        ? $weekdayLabels[(int) $dt->format('w')] . ', ' . $value
        : $value;
    if ($timeOnlyMask !== '' && $value !== '' && !empty($dt)) $displayText = $dt->format($maskToPhp($timeOnlyMask));
    $hasError = !empty($error);
    // `hint-icon`: a ajuda vai para um ⓘ ao lado do rótulo (sai de baixo do campo).
    [$__hintTip, $hint] = \Mad\Support\FieldHint::split($hintIcon ?? false, $hint ?? '', $label ?? '');
    $reqStar  = $required ? ' <span class="mad-required">*</span>' : '';

    // Bloqueado (disabled/readonly) não recebe digitação: sem a máscara, o
    // campo vazio fica em branco em vez de "dd/mm/aaaa" (fórum #353). O CSS
    // `.mad-date-input` cobre o bloqueio que vem depois (disabled-when).
    $placeholder = ($disabled || $readonly) ? '' : strtr($display_mask, ['ii' => 'mm', 'y' => mad_t('mad.ui.year_letter')]);
    // `hide-empty-format`: o formato some do campo vazio fora do foco (o CSS
    // esconde o placeholder; ao focar e ao digitar ele volta).
    $hideEmptyFormat = filter_var($hideEmptyFormat ?? ($hide_empty_format ?? false), FILTER_VALIDATE_BOOLEAN);

    $alpineCfg = json_encode([
        'displayMask'  => $display_mask,
        'databaseMask' => $database_mask,
        'initialValue' => $rawDbValue,
        'min'          => $min ?: '',
        'max'          => $max ?: '',
    ] + ($weekdayLabels ? ['weekdays' => $weekdayLabels] : [])
      + ($timeOnlyMask !== '' ? ['timeOnlyMask' => $timeOnlyMask] : []), JSON_UNESCAPED_UNICODE);

    \Mad\Form\MadFormRegistry::register($name, 'datetime', [
        'label'         => strip_tags($label),
        'required'      => $required,
        'min'           => $min,
        'max'           => $max,
        'display_mask'  => $display_mask,
        'database_mask' => $database_mask,
    ]);
@endphp
@php $_dimStyle = \Mad\Support\CssUnits::dim($width ?? '', $maxWidth ?? '', $labelGap ?? '') . \Mad\Support\CssUnits::labelStyle($labelColor ?? '', $labelSize ?? '', $labelWeight ?? '', $labelItalic ?? false) . \Mad\Support\CssUnits::inputStyle($inputBg ?? '', $inputColor ?? '', $inputWeight ?? '', $inputItalic ?? false, $inputBorderColor ?? '', $inputBorderWidth ?? '', $inputBorderSides ?? ''); @endphp
{{-- Formulário em leitura (fw#498): rótulo e valor no lugar do controle. --}}
@php $__rm = \Mad\Form\ReadMode::mode($__env); @endphp
@if($__rm !== '')
{!! \Mad\Form\ReadMode::field($__rm, ['name' => $name, 'label' => $label, 'raw' => $value, 'text' => $displayText, 'style' => $_dimStyle]) !!}
@else
<div class="mad-field"@if($_dimStyle) style="{{ $_dimStyle }}"@endif>
    @if($label)
        <label class="mad-label" for="{{ $id }}">{!! $label !!}{!! $reqStar !!}{!! \Mad\Support\FieldHint::icon($__hintTip) !!}</label>
    @else
        {!! \Mad\Support\FieldHint::iconLine($__hintTip, $reqStar) !!}
    @endif
    <div class="mad-input-group" style="position:relative;"
         x-data="madDateTimePicker({{ $alpineCfg }})"
         @keydown.escape.window="close()"
         @click.outside="close()">
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="text"
            class="mad-input mad-date-input{{ $hideEmptyFormat ? ' mad-date-input--hide-empty-format' : '' }}{{ \Mad\Support\CssUnits::alignClass($align ?? '') }}{{ $hasError ? ' mad-input-error' : '' }}"
            @if($hasDisplayLayer) :class="{ 'mad-date-input--weekday': weekdayText }" @endif
            value="{{ $value }}"
            placeholder="{{ $placeholder }}"
            autocomplete="off"
            inputmode="numeric"
            @if($required) required @endif
            @if($disabled) disabled @endif
            @if($readonly) readonly @endif
            {!! $attrs !!}
        >
        <button type="button" class="mad-datepicker-btn" tabindex="-1"
                @if($disabled || $readonly) disabled @endif
                @click="toggle()">
            <i data-lucide="calendar-clock" style="width:14px;height:14px;"></i>
        </button>

        @if($hasDisplayLayer)
            {{-- Fora da edição a data aparece com o dia da semana, ou só a hora,
                 por cima do campo; ao editar volta o texto digitável de sempre. --}}
            <span class="mad-date-weekday" x-ref="weekday" x-show="weekdayText" x-cloak aria-hidden="true"
                  x-effect="weekdayText && $nextTick(() => syncWeekdayBox())"><span x-text="weekdayText"></span></span>
        @endif

        @include('components.partials.date-popup', ['withTime' => true, 'opens' => $opens])
    </div>
    {!! \Mad\Support\FieldHint::line($name, $hint, $hasError ? $error : null) !!}
</div>
@endif
