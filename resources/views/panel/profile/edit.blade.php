@extends('layouts.panel')

@section('title', 'Profil')

@section('content')
    <div class="row g-3">
        <div class="col-lg-6">
            <form method="POST" action="{{ route('panel.profile.update') }}" class="card" novalidate>
                @csrf @method('PUT')
                <div class="card-header">Bilgilerim</div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="name" class="form-label">Ad soyad</label>
                        <input id="name" name="name" value="{{ old('name', $user->name) }}" class="form-control @error('name') is-invalid @enderror" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">E-posta</label>
                        <input id="email" value="{{ $user->email }}" class="form-control" readonly>
                    </div>
                    <div>
                        <label for="phone" class="form-label">Telefon</label>
                        <input id="phone" name="phone" value="{{ old('phone', $user->phone) }}" class="form-control @error('phone') is-invalid @enderror">
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="card-footer text-end"><button type="submit" class="btn btn-primary">Kaydet</button></div>
            </form>
        </div>
        <div class="col-lg-6">
            <form method="POST" action="{{ route('panel.profile.password') }}" class="card mb-3" novalidate>
                @csrf @method('PUT')
                <div class="card-header">Parola değiştir</div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="current_password" class="form-label">Mevcut parola</label>
                        <input type="password" id="current_password" name="current_password" class="form-control @error('current_password') is-invalid @enderror" autocomplete="current-password">
                        @error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="new_password" class="form-label">Yeni parola</label>
                        <input type="password" id="new_password" name="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password">
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label for="password_confirmation" class="form-label">Yeni parola (tekrar)</label>
                        <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" autocomplete="new-password">
                    </div>
                </div>
                <div class="card-footer text-end"><button type="submit" class="btn btn-primary">Parolayı değiştir</button></div>
            </form>
            <div class="card">
                <div class="card-header">Güvenlik</div>
                <div class="card-body">
                    <p class="small mb-2">İki adımlı doğrulama: <strong>{{ $user->two_factor_confirmed_at ? 'Açık' : 'Kapalı' }}</strong> · <a href="{{ route('panel.profile.two-factor') }}">Yönet</a></p>
                    <form method="POST" action="{{ route('panel.profile.sessions') }}" class="d-flex gap-2" novalidate>
                        @csrf
                        <input type="password" name="password" class="form-control form-control-sm" placeholder="Parolanız" aria-label="Parolanız" autocomplete="current-password">
                        <button type="submit" class="btn btn-sm btn-outline-danger text-nowrap">Diğer oturumları kapat</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
