@extends('layouts.panel')

@section('title', $role ? $role->label : 'Yeni rol')

@section('content')
    @php($readonly = $role?->is_system)
    @php($chosen = old('permissions', $selected))
    @php($groupLabels = ['musteri' => 'Müşteri', 'arac' => 'Araç', 'randevu' => 'Randevu', 'servis' => 'Servis', 'stok' => 'Stok', 'cari' => 'Cari ve kasa', 'rapor' => 'Raporlar', 'yonetim' => 'Yönetim'])
    <form method="POST" action="{{ $role ? route('panel.roles.update', $role) : route('panel.roles.store') }}" class="card" style="max-width: 860px" novalidate>
        @csrf
        @if ($role) @method('PUT') @endif
        <div class="card-body">
            @if ($readonly)
                <div class="alert alert-light small">Hazır roller değiştirilemez. Farklı yetkiler için kendi rolünüzü oluşturun.</div>
            @endif
            <div class="mb-3">
                <label for="label" class="form-label">Rol adı</label>
                <input id="label" name="label" value="{{ old('label', $role?->label) }}" class="form-control @error('label') is-invalid @enderror" @disabled($readonly) required>
                @error('label')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="row g-3">
                @foreach ($groups as $group => $permissions)
                    <div class="col-md-6">
                        <div class="fw-semibold small mb-1">{{ $groupLabels[$group] ?? $group }}</div>
                        @foreach ($permissions as $name => $label)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $name }}" id="perm-{{ $name }}" @checked(in_array($name, $chosen, true)) @disabled($readonly)>
                                <label class="form-check-label small" for="perm-{{ $name }}">{{ $label }}</label>
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ route('panel.roles.index') }}" class="btn btn-outline-secondary">Geri</a>
            @unless ($readonly)<button type="submit" class="btn btn-primary">Kaydet</button>@endunless
        </div>
    </form>
    @if ($role && ! $readonly)
        <form method="POST" action="{{ route('panel.roles.destroy', $role) }}" class="mt-3">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-sm btn-outline-danger">Rolü sil</button>
        </form>
    @endif
@endsection
