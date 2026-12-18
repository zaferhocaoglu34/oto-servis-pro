<div class="{{ $col ?? 'col-12' }}">
    <label for="{{ $name }}" class="form-label">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type ?? 'text' }}" value="{{ old($name) }}"
           class="form-control @error($name) is-invalid @enderror" @if ($required ?? true) required @endif>
    @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
