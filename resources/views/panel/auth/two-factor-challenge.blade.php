@extends('layouts.panel-auth')

@section('title', 'İki adımlı doğrulama')

@section('content')
    <p class="small">Doğrulama uygulamanızdaki 6 haneli kodu girin.</p>
    <form method="POST" action="{{ route('panel.two-factor.verify') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label for="code" class="form-label">Kod</label>
            <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" class="form-control @error('code') is-invalid @enderror" autofocus>
            @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <details class="mb-3">
            <summary class="small">Telefonunuza erişemiyor musunuz?</summary>
            <label for="recovery_code" class="form-label mt-2">Kurtarma kodu</label>
            <input id="recovery_code" name="recovery_code" class="form-control" autocomplete="off">
        </details>
        <button type="submit" class="btn btn-primary w-100">Doğrula</button>
    </form>
@endsection
