@extends('layouts.panel')

@section('title', $employee ? $employee->fullName() : 'Personel davet et')

@section('content')
    @php($isOwner = $employee?->hasRole(\App\Modules\Core\Support\PermissionCatalog::OWNER_ROLE))
    <form method="POST" action="{{ $employee ? route('panel.staff.update', $employee) : route('panel.staff.store') }}" class="card" style="max-width: 860px" novalidate>
        @csrf
        @if ($employee) @method('PUT') @endif
        <div class="card-body row g-3">
            @unless ($employee)
                <div class="col-md-6">
                    <label for="first_name" class="form-label">Ad</label>
                    <input id="first_name" name="first_name" value="{{ old('first_name') }}" class="form-control @error('first_name') is-invalid @enderror" required>
                    @error('first_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="last_name" class="form-label">Soyad</label>
                    <input id="last_name" name="last_name" value="{{ old('last_name') }}" class="form-control @error('last_name') is-invalid @enderror" required>
                    @error('last_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="email" class="form-label">E-posta</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required>
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Davet bağlantısı bu adrese gönderilir.</div>
                </div>
            @endunless
            <div class="col-md-3">
                <label for="phone" class="form-label">Telefon</label>
                <input id="phone" name="phone" value="{{ old('phone', $employee?->phone) }}" class="form-control @error('phone') is-invalid @enderror">
                @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label for="title" class="form-label">Unvan</label>
                <input id="title" name="title" value="{{ old('title', $employee?->title) }}" class="form-control @error('title') is-invalid @enderror">
                @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <span class="form-label d-block">Roller</span>
                @if ($isOwner)
                    <p class="small text-secondary mb-0">İşletme sahibi: tüm yetkiler. Sahibin rolü değiştirilemez.</p>
                @else
                    @php($chosenRoles = old('roles', $employee?->roles->pluck('name')->all() ?? []))
                    @foreach ($roles as $role)
                        <div class="form-check">
                            <input class="form-check-input @error('roles') is-invalid @enderror" type="checkbox" name="roles[]" value="{{ $role->name }}" id="role-{{ $role->id }}" @checked(in_array($role->name, $chosenRoles, true))>
                            <label class="form-check-label" for="role-{{ $role->id }}">{{ $role->label }}</label>
                        </div>
                    @endforeach
                    @error('roles')<div class="text-danger small">{{ $message }}</div>@enderror
                @endif
            </div>
            <div class="col-md-6">
                <span class="form-label d-block">Şubeler (ilk seçilen ana şube)</span>
                @php($chosenBranches = array_map('intval', old('branches', $employee?->branches->pluck('id')->all() ?? [])))
                @foreach ($branches as $branch)
                    <div class="form-check">
                        <input class="form-check-input @error('branches') is-invalid @enderror" type="checkbox" name="branches[]" value="{{ $branch->id }}" id="branch-{{ $branch->id }}" @checked(in_array($branch->id, $chosenBranches, true))>
                        <label class="form-check-label" for="branch-{{ $branch->id }}">{{ $branch->name }}</label>
                    </div>
                @endforeach
                @error('branches')<div class="text-danger small">{{ $message }}</div>@enderror
            </div>
            <div class="col-12">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" name="is_technician" value="1" id="is_technician" @checked(old('is_technician', $employee?->is_technician))>
                    <label class="form-check-label" for="is_technician">Teknisyen (servis işlerine atanabilir)</label>
                </div>
                @if ($employee && ! $isOwner)
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" name="can_login" value="1" id="can_login" @checked(old('can_login', $employee->can_login))>
                        <label class="form-check-label" for="can_login">Panele giriş yapabilir</label>
                    </div>
                @endif
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ route('panel.staff.index') }}" class="btn btn-outline-secondary">Vazgeç</a>
            <button type="submit" class="btn btn-primary">{{ $employee ? 'Kaydet' : 'Davet gönder' }}</button>
        </div>
    </form>
@endsection
