@extends('layouts.panel-auth')

@section('title', 'Giriş')

@section('content')
    <form method="POST" action="{{ route('panel.login.store') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label for="email" class="form-label">E-posta</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required autofocus autocomplete="username">
            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
            <label for="password" class="form-label">Parola</label>
            <input type="password" id="password" name="password" class="form-control @error('password') is-invalid @enderror" required autocomplete="current-password">
            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" value="1" id="remember" name="remember">
                <label class="form-check-label" for="remember">Beni hatırla</label>
            </div>
            <a href="{{ route('panel.password.request') }}" class="small">Parolamı unuttum</a>
        </div>
        <button type="submit" class="btn btn-primary w-100">Giriş yap</button>
    </form>
@endsection
