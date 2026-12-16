@extends('layouts.auth')

@section('title', 'İki adımlı doğrulamayı kur')

@section('content')
    <p class="small">Süper admin hesabı için iki adımlı doğrulama zorunludur. Google Authenticator, Microsoft Authenticator veya benzeri bir uygulamayla bu kodu okutun.</p>
    <div class="text-center my-3">{!! $qrCode !!}</div>
    <p class="small text-secondary text-break">Kod okutulamıyorsa anahtarı elle girin: <code>{{ $secret }}</code></p>
    <form method="POST" action="{{ route('admin.two-factor.confirm') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label for="code" class="form-label">Uygulamadaki 6 haneli kod</label>
            <input type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6"
                   class="form-control @error('code') is-invalid @enderror" required autofocus>
            @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <button type="submit" class="btn btn-primary w-100">Doğrula ve etkinleştir</button>
    </form>
@endsection
