@extends('layouts.panel')

@section('title', $supplier->exists ? 'Tedarikçiyi düzenle' : 'Yeni tedarikçi')

@section('content')
    @include('panel.stock._nav')
    <form method="POST" action="{{ $supplier->exists ? route('panel.stock.suppliers.update', $supplier) : route('panel.stock.suppliers.store') }}" class="card" novalidate>
        @csrf
        @if ($supplier->exists) @method('PUT') @endif
        <div class="card-body row g-3">
            @if ($supplier->exists)<div class="col-12 small text-secondary">{{ $supplier->supplier_no }}</div>@endif
            @foreach ([
                ['company_name', 'Ünvan', 'col-md-6', 255], ['tax_number', 'Vergi no', 'col-md-3', 11], ['tax_office', 'Vergi dairesi', 'col-md-3', 100],
                ['phone', 'Telefon', 'col-md-3', 20], ['email', 'E-posta', 'col-md-4', 191], ['contact_person', 'Yetkili', 'col-md-5', 150],
            ] as [$field, $label, $col, $max])
                <div class="{{ $col }}">
                    <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                    <input id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $supplier->{$field}) }}" class="form-control @error($field) is-invalid @enderror" maxlength="{{ $max }}">
                    @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            @endforeach
            <div class="col-md-6">
                <label class="form-label" for="address">Adres</label>
                <textarea id="address" name="address" rows="2" class="form-control @error('address') is-invalid @enderror" maxlength="1000">{{ old('address', $supplier->address) }}</textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="notes">Not</label>
                <textarea id="notes" name="notes" rows="2" class="form-control @error('notes') is-invalid @enderror" maxlength="2000">{{ old('notes', $supplier->notes) }}</textarea>
            </div>
            <div class="col-12 form-text">Kart kaydedilince tedarikçinin cari hesabı açılır; borç kesinleşen alış faturalarından oluşur.</div>
        </div>
        <div class="card-footer d-flex gap-2">
            <button class="btn btn-primary">Kaydet</button>
            <a href="{{ route('panel.stock.suppliers.index') }}" class="btn btn-link">Vazgeç</a>
        </div>
    </form>
@endsection
