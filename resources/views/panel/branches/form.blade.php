@extends('layouts.panel')

@section('title', $branch ? $branch->name : 'Yeni şube')

@section('content')
    <form method="POST" action="{{ $branch ? route('panel.branches.update', $branch) : route('panel.branches.store') }}" class="card" style="max-width: 860px" novalidate>
        @csrf
        @if ($branch) @method('PUT') @endif
        <div class="card-body row g-3">
            @foreach ([
                ['code', 'Şube kodu (örn. KDK)', 'col-md-3'],
                ['name', 'Şube adı', 'col-md-9'],
                ['phone', 'Telefon', 'col-md-4'],
                ['email', 'E-posta', 'col-md-8'],
                ['city', 'İl', 'col-md-4'],
                ['district', 'İlçe', 'col-md-4'],
                ['address', 'Adres', 'col-md-4'],
            ] as [$field, $label, $col])
                <div class="{{ $col }}">
                    <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                    <input id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $branch?->{$field}) }}" class="form-control @error($field) is-invalid @enderror">
                    @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            @endforeach
            @if ($branch)
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input @error('is_active') is-invalid @enderror" type="checkbox" role="switch" name="is_active" value="1" id="is_active" @checked(old('is_active', $branch->is_active))>
                        <label class="form-check-label" for="is_active">Aktif</label>
                        @error('is_active')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            @endif
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ route('panel.branches.index') }}" class="btn btn-outline-secondary">Vazgeç</a>
            <button type="submit" class="btn btn-primary">Kaydet</button>
        </div>
    </form>
@endsection
