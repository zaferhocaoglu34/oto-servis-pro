@php($D = \App\Modules\Core\Support\Decimal::class)
<div class="card">
    <div class="card-header">Stok hareketleri</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 small">
            <thead><tr><th>Tarih</th>@if ($showProduct)<th>Ürün</th>@endif<th>Depo</th><th>Tür</th><th class="text-end">Miktar</th><th class="text-end">Kalan</th>@if ($seesCost)<th class="text-end">Birim maliyet</th>@endif<th>Açıklama</th><th>Kişi</th></tr></thead>
            <tbody>
            @forelse ($movements as $movement)
                <tr>
                    <td class="text-nowrap">{{ $movement->created_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</td>
                    @if ($showProduct)<td><a href="{{ route('panel.stock.products.show', $movement->product) }}">{{ $movement->product?->label() }}</a></td>@endif
                    <td>{{ $movement->warehouse?->name }}</td>
                    <td>{{ $movement->movement_type->label() }}</td>
                    <td class="text-end text-nowrap {{ $D::isNegative((string) $movement->quantity) ? 'text-danger' : 'text-success' }}">{{ $D::isNegative((string) $movement->quantity) ? '' : '+' }}{{ $D::forDisplay((string) $movement->quantity) }}</td>
                    <td class="text-end text-nowrap">{{ $D::forDisplay((string) $movement->balance_after) }}</td>
                    @if ($seesCost)<td class="text-end text-nowrap">{{ \App\Modules\Core\Support\Money::format((string) $movement->getRawOriginal('unit_cost')) }}</td>@endif
                    <td>{{ $movement->note }}</td>
                    <td class="text-nowrap">{{ $movement->creator?->fullName() ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-secondary text-center py-3">Hareket yok.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
