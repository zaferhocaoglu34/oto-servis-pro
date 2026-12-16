@extends('layouts.auth')

@section('title', 'İki adımlı doğrulama')

@section('content')
    <p class="small">Doğrulama uygulamanızdaki 6 haneli kodu girin.</p>
    <form method="POST" action="{{ route('admin.two-factor.verify') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label for="code" class="form-label">Doğrulama kodu</label>
            <input type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6"
                   class="form-control @error('code') is-invalid @enderror" autofocus>
            @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <details class="mb-3">
            <summary class="small">Telefonuma erişemiyorum, kurtarma kodu kullan</summary>
            <input type="text" name="recovery_code" class="form-control mt-2" autocomplete="off" placeholder="XXXXX-XXXXX">
        </details>
        <button type="submit" class="btn btn-primary w-100">Giriş yap</button>
    </form>
@endsection
