@extends('layouts.panel')

@section('title', 'Kritik stok')

@section('content')
    @include('panel.stock._nav')
    <p class="small text-secondary">Toplam miktarı (tüm depolar) kritik seviyesine eşit veya altında olan etkin ürünler. Kritik seviyesi boş olan ürün listeye girmez.</p>
    <div class="card mb-3">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Stok kodu</th><th>Ürün</th><th class="text-end">Miktar</th><th class="text-end">Kritik seviye</th><th>Birim</th></tr></thead>
                <tbody>
                @forelse ($products as $product)
                    <tr>
                        <td class="fw-semibold text-nowrap">{{ $product->sku }}</td>
                        <td><a href="{{ route('panel.stock.products.show', $product) }}">{{ $product->name }}</a></td>
                        <td class="text-end text-danger fw-semibold">{{ \App\Modules\Core\Support\Decimal::forDisplay((string) ($product->total_quantity ?? '0')) }}</td>
                        <td class="text-end">{{ \App\Modules\Core\Support\Decimal::forDisplay((string) $product->critical_level) }}</td>
                        <td class="small">{{ $product->unit?->name }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-secondary text-center py-4">Kritik seviyenin altında ürün yok.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @if ($negatives->isNotEmpty())
        <div class="card border-danger">
            <div class="card-header text-danger">Eksi bakiyeli depolar</div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Ürün</th><th>Depo</th><th class="text-end">Miktar</th></tr></thead>
                    <tbody>
                    @foreach ($negatives as $stock)
                        <tr>
                            <td><a href="{{ route('panel.stock.products.show', $stock->product) }}">{{ $stock->product?->label() }}</a></td>
                            <td>{{ $stock->warehouse?->name }}</td>
                            <td class="text-end text-danger fw-semibold">{{ \App\Modules\Core\Support\Decimal::forDisplay((string) $stock->quantity) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
