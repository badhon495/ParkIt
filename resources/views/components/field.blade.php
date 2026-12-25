@props(['name', 'label', 'type' => 'text', 'value' => null, 'options' => null, 'empty' => 'Choose one', 'hint' => null, 'optional' => false])
@php
    $key = rtrim($name, '[]');
    $error = $errors->first($key) ?: $errors->first($key.'.*');
    $current = in_array($type, ['password', 'file']) ? null : old($key, $value);
    $current = is_array($current) ? null : $current; // A list sent in place of text would crash the page.
    $describedBy = trim(($hint ? "$key-hint " : '').($error ? "$key-error" : ''));
    $attributes = $attributes->merge(array_filter(['aria-describedby' => $describedBy, 'aria-invalid' => $error ? 'true' : null]));
@endphp
<div class="field">
    <label for="{{ $key }}">{{ $label }}@if ($optional) <span class="hint">(optional)</span>@endif</label>
    @if ($options !== null)
        <select id="{{ $key }}" name="{{ $name }}" {{ $attributes }}>
            <option value="">{{ $empty }}</option>
            @foreach ($options as $option => $text)
                @if (is_array($text))
                    <optgroup label="{{ $option }}">
                        @foreach ($text as $value => $label)
                            <option value="{{ $value }}" @selected((string) $value === (string) $current)>{{ $label }}</option>
                        @endforeach
                    </optgroup>
                @else
                    <option value="{{ $option }}" @selected((string) $option === (string) $current)>{{ $text }}</option>
                @endif
            @endforeach
        </select>
    @elseif ($type === 'textarea')
        <textarea id="{{ $key }}" name="{{ $name }}" rows="4" {{ $attributes }}>{{ $current }}</textarea>
    @else
        <input id="{{ $key }}" name="{{ $name }}" type="{{ $type }}" @if ($current !== null) value="{{ $current }}" @endif {{ $attributes }}>
    @endif
    @if ($hint)<p class="hint" id="{{ $key }}-hint">{{ $hint }}</p>@endif
    @if ($error)<p class="error" id="{{ $key }}-error">{{ $error }}</p>@endif
</div>
