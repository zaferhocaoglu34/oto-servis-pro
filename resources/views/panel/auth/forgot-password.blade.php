@extends('layouts.panel-auth')

@section('title', 'Parola sıfırlama')

@section('content')
    <form method="POST" action="{{ route('panel.password.email') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label for="email" class="form-label">E-posta</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required autofocus>
            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <button type="submit" class="btn btn-primary w-100">Sıfırlama bağlantısı gönder</button>
        <a href="{{ route('panel.login') }}" class="d-block text-center small mt-3">Girişe dön</a>
    </form>
@endsection
