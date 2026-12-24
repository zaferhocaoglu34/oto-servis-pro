@extends('layouts.panel')

@section('title', $product->exists ? 'Ürünü düzenle' : 'Yeni ürün')

@section('content')
    @include('panel.stock._nav')
    @php($raw = fn (string $key) => $product->exists ? $product->getRawOriginal($key) : null)
    <form method="POST" action="{{ $product->exists ? route('panel.stock.products.update', $product) : route('panel.stock.products.store') }}" class="card" novalidate>
        @csrf
        @if ($product->exists) @method('PUT') @endif
        <div class="card-body row g-3">
            @error('form')<div class="col-12"><div class="alert alert-danger mb-0">{{ $message }}</div></div>@enderror
            <div class="col-md-3">
                <label class="form-label" for="sku">Stok kodu</label>
                <input id="sku" name="sku" value="{{ old('sku', $product->sku) }}" class="form-control text-uppercase @error('sku') is-invalid @enderror" maxlength="50" required>
                @error('sku')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="name">Ürün adı</label>
                <input id="name" name="name" value="{{ old('name', $product->name) }}" class="form-control @error('name') is-invalid @enderror" maxlength="255" required>
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label" for="brand">Marka</label>
                <input id="brand" name="brand" value="{{ old('brand', $product->brand) }}" class="form-control @error('brand') is-invalid @enderror" maxlength="100">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="barcode">Barkod</label>
                <input id="barcode" name="barcode" value="{{ old('barcode', $product->barcode) }}" class="form-control @error('barcode') is-invalid @enderror" maxlength="50" data-scanner-field>
                @error('barcode')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text">Barkod okuyucuyla okutabilirsiniz.</div>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="oem_no">OEM no</label>
                <input id="oem_no" name="oem_no" value="{{ old('oem_no', $product->oem_no) }}" class="form-control text-uppercase @error('oem_no') is-invalid @enderror" maxlength="50">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="category_id">Kategori</label>
                <select id="category_id" name="category_id" class="form-select @error('category_id') is-invalid @enderror">
                    <option value="">—</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((int) old('category_id', $product->category_id) === $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="unit_id">Birim</label>
                <select id="unit_id" name="unit_id" class="form-select @error('unit_id') is-invalid @enderror" required>
                    @foreach ($units as $unit)
                        <option value="{{ $unit->id }}" @selected((int) old('unit_id', $product->unit_id) === $unit->id)>{{ $unit->name }}</option>
                    @endforeach
                </select>
                @error('unit_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label" for="sale_price">Satış fiyatı (TL)</label>
                <input id="sale_price" name="sale_price" value="{{ old('sale_price', $raw('sale_price')) }}" class="form-control @error('sale_price') is-invalid @enderror" inputmode="decimal">
                @error('sale_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text">Servis satırına Aşama 8'de (ücretlendirme) yansır.</div>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="vat_rate">KDV %</label>
                <input id="vat_rate" name="vat_rate" value="{{ old('vat_rate', $raw('vat_rate')) }}" class="form-control @error('vat_rate') is-invalid @enderror" inputmode="decimal" placeholder="Varsayılan">
                @error('vat_rate')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3 d-flex align-items-center pt-4">
                <input type="hidden" name="price_includes_vat" value="0">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="price_includes_vat" name="price_includes_vat" value="1" @checked(old('price_includes_vat', $product->price_includes_vat ?? true))>
                    <label class="form-check-label" for="price_includes_vat">Satış fiyatı KDV dahil</label>
                </div>
            </div>
            @if ($seesCost)
                <div class="col-md-2">
                    <label class="form-label" for="purchase_price">Alış fiyatı (TL)</label>
                    <input id="purchase_price" name="purchase_price" value="{{ old('purchase_price', $raw('purchase_price')) }}" class="form-control @error('purchase_price') is-invalid @enderror" inputmode="decimal">
                    @error('purchase_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Bilgi amaçlı; maliyet alış faturasından hesaplanır.</div>
                </div>
            @endif
            <div class="col-md-2">
                <label class="form-label" for="critical_level">Kritik seviye</label>
                <input id="critical_level" name="critical_level" value="{{ old('critical_level', $raw('critical_level')) }}" class="form-control @error('critical_level') is-invalid @enderror" inputmode="decimal">
                @error('critical_level')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3 d-flex align-items-center pt-4">
                <input type="hidden" name="is_stock_tracked" value="0">
                <div class="form-check">
                    <input class="form-check-input @error('is_stock_tracked') is-invalid @enderror" type="checkbox" id="is_stock_tracked" name="is_stock_tracked" value="1" @checked(old('is_stock_tracked', $product->is_stock_tracked ?? true))>
                    <label class="form-check-label" for="is_stock_tracked">Stok takibi</label>
                    @error('is_stock_tracked')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            @if (! $product->exists && $seesCost)
                <div class="col-12"><hr class="my-1"><div class="fw-semibold small">Açılış stoku (isteğe bağlı)</div></div>
                <div class="col-md-3">
                    <label class="form-label" for="opening_warehouse_id">Depo</label>
                    <select id="opening_warehouse_id" name="opening_warehouse_id" class="form-select @error('opening_warehouse_id') is-invalid @enderror">
                        <option value="">—</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((int) old('opening_warehouse_id') === $warehouse->id)>{{ $warehouse->name }} · {{ $warehouse->branch?->name }}</option>
                        @endforeach
                    </select>
                    @error('opening_warehouse_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="opening_quantity">Miktar</label>
                    <input id="opening_quantity" name="opening_quantity" value="{{ old('opening_quantity') }}" class="form-control @error('opening_quantity') is-invalid @enderror" inputmode="decimal">
                    @error('opening_quantity')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="opening_cost">Birim maliyet (TL)</label>
                    <input id="opening_cost" name="opening_cost" value="{{ old('opening_cost') }}" class="form-control @error('opening_cost') is-invalid @enderror" inputmode="decimal">
                    @error('opening_cost')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            @endif
        </div>
        <div class="card-footer d-flex gap-2">
            <button class="btn btn-primary">Kaydet</button>
            <a href="{{ $product->exists ? route('panel.stock.products.show', $product) : route('panel.stock.products.index') }}" class="btn btn-link">Vazgeç</a>
        </div>
    </form>
    @if (! $product->exists)
        <form method="POST" action="{{ route('panel.stock.categories.store') }}" class="card mt-3" novalidate>
            @csrf
            <div class="card-body d-flex flex-wrap gap-2 align-items-end">
                <div>
                    <label class="form-label small" for="category_name">Yeni kategori</label>
                    <input id="category_name" name="category_name" class="form-control form-control-sm @error('category_name') is-invalid @enderror" maxlength="100">
                    @error('category_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <button class="btn btn-sm btn-outline-secondary">Kategori ekle</button>
            </div>
        </form>
    @endif
@endsection
