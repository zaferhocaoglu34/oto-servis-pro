@extends('layouts.public')

@section('title', 'E-posta doğrulama')

@section('content')
    <p><strong>{{ $registration->email }}</strong> adresine 6 haneli bir doğrulama kodu gönderdik. Kod {{ $ttlMinutes }} dakika geçerlidir.</p>

    <form method="POST" action="{{ route('registration.verify.store', $registration) }}" novalidate>
        @csrf
        <label for="code" class="form-label">Doğrulama kodu</label>
        <input id="code" name="code" inputmode="numeric" maxlength="6" autocomplete="one-time-code"
               class="form-control form-control-lg @error('code') is-invalid @enderror" required autofocus>
        @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <button type="submit" class="btn btn-primary w-100 mt-3">Doğrula ve kurulumu başlat</button>
    </form>

    <form method="POST" action="{{ route('registration.resend', $registration) }}" class="mt-3 text-center">
        @csrf
        <button type="submit" class="btn btn-link btn-sm">Kodu yeniden gönder</button>
    </form>
@endsection
