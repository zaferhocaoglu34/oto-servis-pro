@extends('layouts.panel')

@section('title', 'İki adımlı doğrulama')

@section('content')
    <div class="card" style="max-width: 640px">
        <div class="card-body">
            @if ($recoveryCodes)
                <div class="alert alert-info">
                    <div class="fw-semibold mb-2">Kurtarma kodlarınız (yalnızca şimdi gösteriliyor):</div>
                    <div class="font-monospace">@foreach ($recoveryCodes as $code)<div>{{ $code }}</div>@endforeach</div>
                </div>
            @endif

            @if ($user->two_factor_confirmed_at)
                <p>İki adımlı doğrulama <strong>açık</strong>.</p>
                @if ($required)
                    <p class="small text-secondary mb-0">İşletmeniz iki adımlı doğrulamayı zorunlu kıldığı için kapatılamaz.</p>
                @else
                    <form method="POST" action="{{ route('panel.profile.two-factor.disable') }}" class="d-flex gap-2" novalidate>
                        @csrf @method('DELETE')
                        <input type="password" name="password" class="form-control @error('password') is-invalid @enderror" placeholder="Parolanız" aria-label="Parolanız">
                        <button type="submit" class="btn btn-outline-danger text-nowrap">Kapat</button>
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </form>
                @endif
            @else
                <p>Google Authenticator veya benzeri bir uygulamayla aşağıdaki kodu okutun, ardından uygulamadaki 6 haneli kodu girin.</p>
                <div class="mb-3">{!! $qr !!}</div>
                <p class="small text-secondary">Elle giriş anahtarı: <span class="font-monospace">{{ $secret }}</span></p>
                <form method="POST" action="{{ route('panel.profile.two-factor.enable') }}" class="d-flex gap-2" novalidate>
                    @csrf
                    <input name="code" inputmode="numeric" class="form-control @error('code') is-invalid @enderror" placeholder="6 haneli kod" aria-label="Kod" autocomplete="one-time-code">
                    <button type="submit" class="btn btn-primary text-nowrap">Etkinleştir</button>
                    @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </form>
            @endif
        </div>
    </div>
@endsection
