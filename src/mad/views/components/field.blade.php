@props(['label' => '', 'name' => '', 'hint' => '', 'error' => '', 'required' => false, 'class' => ''])
@php
    $hasError = !empty($error);
@endphp

<div class="mad-field {{ $class }}">
    <label class="mad-label">
        {{ $label }}
        @if($required)
            <span class="mad-required" aria-hidden="true">*</span>
        @endif
    </label>

    {!! $slot !!}

    {!! \Mad\Support\FieldHint::line($name, $hint, $hasError ? $error : null) !!}
</div>
