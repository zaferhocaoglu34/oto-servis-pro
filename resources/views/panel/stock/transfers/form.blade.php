@extends('layouts.panel')

@section('title', 'Yeni transfer')

@section('content')
    @include('panel.stock._nav')
    @include('panel.stock._item_errors')
    @php($rows = array_values(array_merge(old('items', []), array_fill(0, max(3, 8 - count(old('items', []))), []))))
    <form method="POST" action="{{ route('panel.stock.transfers.store') }}" class="card" novalidate data-line-form>
        @csrf
        <div class="card-body row g-3">
            @foreach (['from_warehouse_id' => 'Kaynak depo', 'to_warehouse_id' => 'Hedef depo'] as $field => $label)
                <div class="col-md-4">
                    <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                    <select id="{{ $field }}" name="{{ $field }}" class="form-select @error($field) is-invalid @enderror" required>
                        <option value="">Seçin</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((int) old($field) === $warehouse->id)>{{ $warehouse->name }} · {{ $warehouse->branch?->name }}</option>
                        @endforeach
                    </select>
                    @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            @endforeach
            <div class="col-md-4">
                <label class="form-label" for="note">Not</label>
                <input id="note" name="note" value="{{ old('note') }}" class="form-control" maxlength="500">
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th style="min-width: 320px">Ürün (stok kodu, ad veya barkod)</th><th style="width: 180px">Miktar</th></tr></thead>
                <tbody data-line-rows>
                @foreach ($rows as $i => $row)
                    <tr data-line-row>
                        <td><input name="items[{{ $i }}][product_code]" value="{{ $row['product_code'] ?? '' }}" list="product-options" class="form-control form-control-sm" data-scanner-field autocomplete="off" aria-label="Ürün"></td>
                        <td><input name="items[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? '' }}" class="form-control form-control-sm" inputmode="decimal" aria-label="Miktar"></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex flex-wrap gap-2 align-items-center">
            <button class="btn btn-primary">Transferi kaydet</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" data-line-add>Satır ekle</button>
            <span class="small text-secondary">Çıkış ve giriş birlikte yazılır; kaynak depoda yeterli stok yoksa transfer kaydedilmez.</span>
        </div>
    </form>
    @include('panel.stock._product_options')
@endsection
