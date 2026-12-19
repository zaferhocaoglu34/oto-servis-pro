@extends('layouts.public')

@section('title', $existingAccount ?? false ? 'Daveti kabul edin' : 'Parolanızı belirleyin')

@section('content')
    @if ($membership === null)
        <div class="alert alert-warning mb-0">Bu davet bağlantısı geçersiz ya da süresi dolmuş. Yeni bağlantı için işletme yöneticinizle iletişime geçin.</div>
    @else
        <form method="POST" action="{{ route('invitation.accept', ['token' => $token]) }}" novalidate>
            @csrf
            <div class="mb-3">
                <label for="email" class="form-label">E-posta</label>
                <input id="email" type="email" value="{{ $user->email }}" class="form-control" readonly autocomplete="username">
            </div>
            @if ($existingAccount)
                <p><strong>{{ $tenant->display_name }}</strong> paneline katılmak için mevcut parolanızı girin.</p>
                <div class="mb-4">
                    <label for="current_password" class="form-label">Parola</label>
                    <input id="current_password" name="current_password" type="password" class="form-control @error('current_password') is-invalid @enderror" required autocomplete="current-password">
                    @error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <button type="submit" class="btn btn-primary w-100">Daveti kabul et</button>
            @else
                <p><strong>{{ $tenant->display_name }}</strong> paneli için parolanızı belirleyin.</p>
                <div class="mb-3">
                    <label for="password" class="form-label">Parola</label>
                    <input id="password" name="password" type="password" class="form-control @error('password') is-invalid @enderror" required autocomplete="new-password">
                    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">En az 10 karakter; büyük harf, küçük harf ve rakam içermeli.</div>
                </div>
                <div class="mb-4">
                    <label for="password_confirmation" class="form-label">Parola (tekrar)</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" class="form-control" required autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-primary w-100">Parolayı kaydet</button>
            @endif
        </form>
    @endif
@endsection
