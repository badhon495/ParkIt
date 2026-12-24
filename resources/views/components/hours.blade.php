{{-- All 24 hours as parking bays. $open limits which ones can be chosen; null means any. --}}
@props(['name', 'legend', 'hint', 'selected' => [], 'open' => null])
@php
    $chosen = array_map('intval', array_filter((array) old($name, $selected), 'is_numeric'));
    $error = $errors->first($name) ?: $errors->first($name.'.*');
@endphp
<fieldset class="field" aria-describedby="{{ $name }}-hint">
    <legend class="legend">{{ $legend }}</legend>
    <p class="hint" id="{{ $name }}-hint">{{ $hint }}</p>
    @if ($error)<p class="error">{{ $error }}</p>@endif
    <div class="bays {{ $open === null ? 'is-schedule' : '' }}">
        @foreach ([range(0, 11), range(12, 23)] as $row)
            <div class="bay-row">
                @foreach ($row as $hour)
                    @php $closed = $open !== null && ! in_array($hour, $open, true); @endphp
                    <label class="bay {{ $closed ? 'is-closed' : '' }}">
                        <input type="checkbox" name="{{ $name }}[]" value="{{ $hour }}" @checked(! $closed && in_array($hour, $chosen, true)) @if ($closed) disabled data-closed @endif>
                        <span class="bay-hour" aria-hidden="true">{{ sprintf('%02d', $hour) }}</span>
                        <span class="sr-only">{{ sprintf('%02d:00 to %02d:00', $hour, ($hour + 1) % 24) }}<span data-state>{{ $closed ? ', closed' : '' }}</span></span>
                    </label>
                @endforeach
            </div>
        @endforeach
    </div>
</fieldset>
