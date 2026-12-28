{{-- Aynı sayfadaki birden çok formdan yalnız gönderilen form eski değerini ve hatasını gösterir (_form). --}}
@php
    $submitted = old('_form') === $form;
    $fieldId = $form.'_'.$name;
    $fieldValue = $submitted ? old($name, $value ?? '') : ($value ?? '');
    $fieldError = $submitted ? $errors->first($name) : '';
@endphp
<div class="mb-2">
    <label class="form-label small mb-1" for="{{ $fieldId }}">{{ $label }}</label>
    @isset($options)
        <select id="{{ $fieldId }}" name="{{ $name }}" class="form-select form-select-sm {{ $fieldError !== '' ? 'is-invalid' : '' }}">
            @isset($empty)<option value="">{{ $empty }}</option>@endisset
            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}" @selected((string) $fieldValue === (string) $optionValue)>{{ $optionLabel }}</option>
            @endforeach
        </select>
    @else
        <input id="{{ $fieldId }}" name="{{ $name }}" type="{{ $type ?? 'text' }}" value="{{ $fieldValue }}" class="form-control form-control-sm {{ $fieldError !== '' ? 'is-invalid' : '' }}"
            @isset($max) maxlength="{{ $max }}" @endisset @isset($maxDate) max="{{ $maxDate }}" @endisset @if (! empty($money)) inputmode="decimal" autocomplete="off" placeholder="0,00" @endif>
    @endisset
    @if ($fieldError !== '')<div class="invalid-feedback">{{ $fieldError }}</div>@endif
    @isset($hint)<div class="form-text">{{ $hint }}</div>@endisset
</div>
