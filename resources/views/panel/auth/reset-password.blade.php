@extends('layouts.panel-auth')

@section('title', 'Yeni parola')

@section('content')
    <form method="POST" action="{{ route('panel.password.update') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="mb-3">
            <label for="email" class="form-label">E-posta</label>
            <input type="email" id="email" name="email" value="{{ old('email', $email) }}" class="form-control @error('email') is-invalid @enderror" required autocomplete="username">
            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
            <label for="password" class="form-label">Yeni parola</label>
            <input type="password" id="password" name="password" class="form-control @error('password') is-invalid @enderror" required autocomplete="new-password">
            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="form-text">En az 10 karakter; büyük harf, küçük harf ve rakam içermeli.</div>
        </div>
        <div class="mb-4">
            <label for="password_confirmation" class="form-label">Yeni parola (tekrar)</label>
            <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" required autocomplete="new-password">
        </div>
        <button type="submit" class="btn btn-primary w-100">Parolayı değiştir</button>
    </form>
@endsection
