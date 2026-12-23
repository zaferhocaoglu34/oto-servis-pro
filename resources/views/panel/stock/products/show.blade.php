@extends('layouts.panel')

@section('title', $product->name)

@section('content')
    @include('panel.stock._nav')
    @php($D = \App\Modules\Core\Support\Decimal::class)
    @php($M = \App\Modules\Core\Support\Money::class)
    @php($writable = ! $panelRestricted)
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-3">
        <div>
            <div class="small text-secondary">{{ $product->sku }}{{ $product->barcode ? ' · Barkod '.$product->barcode : '' }}{{ $product->oem_no ? ' · OEM '.$product->oem_no : '' }}</div>
            <h2 class="h5 mb-0">{{ $product->name }} @unless ($product->is_active)<span class="badge text-bg-secondary">Pasif</span>@endunless</h2>
        </div>
        @if ($canManage && $writable)
            <div class="d-flex gap-2">
                <a href="{{ route('panel.stock.products.edit', $product) }}" class="btn btn-outline-primary btn-sm">Düzenle</a>
                <form method="POST" action="{{ route('panel.stock.products.toggle', $product) }}">@csrf<button class="btn btn-outline-secondary btn-sm">{{ $product->is_active ? 'Pasifleştir' : 'Etkinleştir' }}</button></form>
                @if ($movements->total() === 0)
                    <form method="POST" action="{{ route('panel.stock.products.destroy', $product) }}">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm">Sil</button></form>
                @endif
            </div>
        @endif
    </div>
    @error('form')<div class="alert alert-danger">{{ $message }}</div>@enderror

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="card-body small">
                    <dl class="row mb-0">
                        <dt class="col-6 fw-normal text-secondary">Kategori</dt><dd class="col-6">{{ $product->category?->name ?? '—' }}</dd>
                        <dt class="col-6 fw-normal text-secondary">Marka</dt><dd class="col-6">{{ $product->brand ?? '—' }}</dd>
                        <dt class="col-6 fw-normal text-secondary">Birim</dt><dd class="col-6">{{ $product->unit?->name }}</dd>
                        <dt class="col-6 fw-normal text-secondary">Satış fiyatı</dt><dd class="col-6">{{ $M::format((string) $product->sale_price) }} {{ $product->price_includes_vat ? '(KDV dahil)' : '(KDV hariç)' }}</dd>
                        <dt class="col-6 fw-normal text-secondary">KDV</dt><dd class="col-6">%{{ $D::forDisplay((string) $product->vat_rate) }}</dd>
                        @if ($seesCost)
                            <dt class="col-6 fw-normal text-secondary">Alış fiyatı</dt><dd class="col-6">{{ $product->getRawOriginal('purchase_price') !== null ? $M::format((string) $product->getRawOriginal('purchase_price')) : '—' }}</dd>
                            <dt class="col-6 fw-normal text-secondary">Ortalama maliyet</dt><dd class="col-6" data-average-cost>{{ $M::format((string) $product->getRawOriginal('average_cost')) }}</dd>
                        @endif
                        <dt class="col-6 fw-normal text-secondary">Kritik seviye</dt><dd class="col-6">{{ $product->critical_level !== null ? $D::forDisplay((string) $product->critical_level) : '—' }}</dd>
                        <dt class="col-6 fw-normal text-secondary">Stok takibi</dt><dd class="col-6">{{ $product->is_stock_tracked ? 'Açık' : 'Kapalı (hareket yazılmaz)' }}</dd>
                    </dl>
                </div>
            </div>
            <div class="card mb-3">
                <div class="card-header">Depolardaki miktar</div>
                <ul class="list-group list-group-flush small">
                    @forelse ($stocks as $stock)
                        <li class="list-group-item d-flex justify-content-between">
                            <span>{{ $stock->warehouse?->name }} <span class="text-secondary">· {{ $stock->warehouse?->branch?->name }}</span></span>
                            <span class="fw-semibold {{ $D::isNegative((string) $stock->quantity) ? 'text-danger' : '' }}">{{ $D::forDisplay((string) $stock->quantity) }} {{ $product->unit?->name }}</span>
                        </li>
                    @empty
                        <li class="list-group-item text-secondary">Henüz stok hareketi yok.</li>
                    @endforelse
                </ul>
            </div>
            @if ($canAdjust && $writable && $product->is_stock_tracked)
                <form method="POST" action="{{ route('panel.stock.products.adjust', $product) }}" class="card" novalidate>
                    @csrf
                    <div class="card-header">Elle düzeltme</div>
                    <div class="card-body row g-2 small">
                        <div class="col-12">
                            <select name="warehouse_id" class="form-select form-select-sm @error('warehouse_id') is-invalid @enderror" aria-label="Depo">
                                @foreach ($warehouses as $warehouse)
                                    <option value="{{ $warehouse->id }}" @selected((int) old('warehouse_id') === $warehouse->id)>{{ $warehouse->name }}</option>
                                @endforeach
                            </select>
                            @error('warehouse_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-6">
                            <select name="direction" class="form-select form-select-sm" aria-label="Yön">
                                <option value="in" @selected(old('direction') === 'in')>Giriş (+)</option>
                                <option value="out" @selected(old('direction') === 'out')>Çıkış (−)</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <input name="quantity" value="{{ old('quantity') }}" class="form-control form-control-sm @error('quantity') is-invalid @enderror" inputmode="decimal" placeholder="Miktar" aria-label="Miktar">
                        </div>
                        @error('quantity')<div class="col-12 text-danger">{{ $message }}</div>@enderror
                        <div class="col-12">
                            <input name="reason" value="{{ old('reason') }}" class="form-control form-control-sm @error('reason') is-invalid @enderror" maxlength="255" placeholder="Gerekçe (zorunlu)" aria-label="Gerekçe">
                            @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12"><button class="btn btn-sm btn-outline-primary">Düzeltmeyi kaydet</button></div>
                        <div class="col-12 form-text">Düzeltme güncel ortalama maliyetle yazılır ve geri alınamaz; yanlışsa ters yönde yeni düzeltme girin.</div>
                    </div>
                </form>
            @endif
        </div>
        <div class="col-lg-8">
            @include('panel.stock.movements._table', ['movements' => $movements, 'showProduct' => false])
            <div class="mt-3">{{ $movements->links() }}</div>
        </div>
    </div>
@endsection
