@extends('layouts.panel')

@section('title', $invoice->exists ? 'Taslak alış faturası' : 'Yeni alış faturası')

@section('content')
    @include('panel.stock._nav')
    @include('panel.stock._item_errors')
    @php($rows = old('items', $items))
    @php($rows = array_values(array_merge($rows, array_fill(0, max(3, 8 - count($rows)), []))))
    <form method="POST" action="{{ $invoice->exists ? route('panel.stock.purchases.update', $invoice) : route('panel.stock.purchases.store') }}" class="card" novalidate data-line-form>
        @csrf
        @if ($invoice->exists) @method('PUT') @endif
        <div class="card-body row g-3">
            <div class="col-md-4">
                <label class="form-label" for="supplier_id">Tedarikçi</label>
                <select id="supplier_id" name="supplier_id" class="form-select @error('supplier_id') is-invalid @enderror" required>
                    <option value="">Seçin</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected((int) old('supplier_id', $invoice->supplier_id) === $supplier->id)>{{ $supplier->company_name }} ({{ $supplier->supplier_no }})</option>
                    @endforeach
                </select>
                @error('supplier_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                @if ($suppliers->isEmpty())<div class="form-text">Önce <a href="{{ route('panel.stock.suppliers.create') }}">tedarikçi ekleyin</a>.</div>@endif
            </div>
            <div class="col-md-3">
                <label class="form-label" for="warehouse_id">Giriş deposu</label>
                <select id="warehouse_id" name="warehouse_id" class="form-select @error('warehouse_id') is-invalid @enderror" required>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected((int) old('warehouse_id', $invoice->warehouse_id) === $warehouse->id)>{{ $warehouse->name }} · {{ $warehouse->branch?->name }}</option>
                    @endforeach
                </select>
                @error('warehouse_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-2">
                <label class="form-label" for="invoice_no">Fatura no</label>
                <input id="invoice_no" name="invoice_no" value="{{ old('invoice_no', $invoice->invoice_no) }}" class="form-control text-uppercase @error('invoice_no') is-invalid @enderror" maxlength="50" required>
                @error('invoice_no')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label" for="invoice_date">Fatura tarihi</label>
                <input type="date" id="invoice_date" name="invoice_date" value="{{ old('invoice_date', $invoice->invoice_date?->format('Y-m-d') ?? now()->toDateString()) }}" class="form-control @error('invoice_date') is-invalid @enderror" required>
                @error('invoice_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label" for="due_date">Vade tarihi</label>
                <input type="date" id="due_date" name="due_date" value="{{ old('due_date', $invoice->due_date?->format('Y-m-d')) }}" class="form-control @error('due_date') is-invalid @enderror">
                @error('due_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-9">
                <label class="form-label" for="note">Not</label>
                <input id="note" name="note" value="{{ old('note', $invoice->note) }}" class="form-control" maxlength="2000">
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th style="min-width: 320px">Ürün (stok kodu, ad veya barkod)</th><th>Miktar</th><th>Birim fiyat (KDV hariç)</th><th>İndirim (TL)</th><th>KDV %</th></tr></thead>
                <tbody data-line-rows>
                @foreach ($rows as $i => $row)
                    <tr data-line-row>
                        <td><input name="items[{{ $i }}][product_code]" value="{{ $row['product_code'] ?? ($row['product_label'] ?? '') }}" list="product-options" class="form-control form-control-sm" data-scanner-field autocomplete="off" aria-label="Ürün"></td>
                        <td><input name="items[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? '' }}" class="form-control form-control-sm" inputmode="decimal" aria-label="Miktar"></td>
                        <td><input name="items[{{ $i }}][unit_price]" value="{{ $row['unit_price'] ?? '' }}" class="form-control form-control-sm" inputmode="decimal" aria-label="Birim fiyat"></td>
                        <td><input name="items[{{ $i }}][discount_amount]" value="{{ $row['discount_amount'] ?? '' }}" class="form-control form-control-sm" inputmode="decimal" aria-label="İndirim"></td>
                        <td><input name="items[{{ $i }}][vat_rate]" value="{{ $row['vat_rate'] ?? '' }}" class="form-control form-control-sm" inputmode="decimal" placeholder="Ürünün" aria-label="KDV oranı"></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex flex-wrap gap-2 align-items-center">
            <button class="btn btn-primary">Taslağı kaydet</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" data-line-add>Satır ekle</button>
            <span class="small text-secondary">Boş satırlar atlanır. Taslak stoka girmez; kaydettikten sonra faturayı kesinleştirin. Tutarlar kuruşa yuvarlanır.</span>
        </div>
    </form>
    @include('panel.stock._product_options')
@endsection
