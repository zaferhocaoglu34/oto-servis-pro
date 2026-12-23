@extends('layouts.panel')

@section('title', 'Stok')

@section('content')
    @include('panel.stock._nav')
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-end mb-3">
        <form method="GET" action="{{ route('panel.stock.products.index') }}" class="d-flex flex-wrap gap-2" role="search">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" style="min-width: 280px" placeholder="Stok kodu, barkod, OEM no veya ürün adı" aria-label="Ürün ara" autofocus>
            <select name="kategori" class="form-select" style="width: auto" aria-label="Kategori">
                <option value="">Tüm kategoriler</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((int) ($filters['kategori'] ?? 0) === $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
            <select name="durum" class="form-select" style="width: auto" aria-label="Durum">
                <option value="etkin" @selected(($filters['durum'] ?? 'etkin') === 'etkin')>Etkin ürünler</option>
                <option value="pasif" @selected(($filters['durum'] ?? '') === 'pasif')>Pasif ürünler</option>
                <option value="tumu" @selected(($filters['durum'] ?? '') === 'tumu')>Tümü</option>
            </select>
            <button class="btn btn-outline-secondary">Ara</button>
        </form>
        @if ($canManage && ! $panelRestricted)
            <a href="{{ route('panel.stock.products.create') }}" class="btn btn-primary">Yeni ürün</a>
        @endif
    </div>
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Stok kodu</th><th>Ürün</th><th>Kategori</th><th class="text-end">Miktar</th><th>Birim</th>@if ($seesCost)<th class="text-end">Ort. maliyet</th>@endif<th class="text-end">Satış fiyatı</th></tr></thead>
                <tbody>
                @forelse ($products as $product)
                    @php($total = (string) ($product->total_quantity ?? '0'))
                    @php($isCritical = $product->is_stock_tracked && $product->critical_level !== null && \App\Modules\Core\Support\Decimal::cmp($total, (string) $product->critical_level) <= 0)
                    <tr class="{{ $product->is_active ? '' : 'text-secondary' }}">
                        <td class="text-nowrap fw-semibold">{{ $product->sku }}</td>
                        <td>
                            <a href="{{ route('panel.stock.products.show', $product) }}">{{ $product->name }}</a>
                            @if ($product->brand)<span class="small text-secondary">· {{ $product->brand }}</span>@endif
                            @if ($product->oem_no)<div class="small text-secondary">OEM {{ $product->oem_no }}</div>@endif
                        </td>
                        <td class="small">{{ $product->category?->name ?? '—' }}</td>
                        <td class="text-end text-nowrap {{ \App\Modules\Core\Support\Decimal::isNegative($total) ? 'text-danger fw-semibold' : ($isCritical ? 'text-warning-emphasis fw-semibold' : '') }}">
                            {{ $product->is_stock_tracked ? \App\Modules\Core\Support\Decimal::forDisplay($total) : 'Takipsiz' }}
                        </td>
                        <td class="small">{{ $product->unit?->name }}</td>
                        @if ($seesCost)<td class="text-end text-nowrap">{{ \App\Modules\Core\Support\Money::format((string) $product->getRawOriginal('average_cost')) }}</td>@endif
                        <td class="text-end text-nowrap">{{ \App\Modules\Core\Support\Money::format((string) $product->sale_price) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-secondary text-center py-4">{{ ($filters['q'] ?? '') !== '' ? 'Aramaya uyan ürün yok.' : 'Henüz ürün kaydı yok.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $products->links() }}</div>
@endsection
