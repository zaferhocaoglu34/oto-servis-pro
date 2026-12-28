@php
    $M = \App\Modules\Core\Support\Money::class;
    $D = \App\Modules\Core\Support\Decimal::class;
    $tz = 'Europe/Istanbul';
    $final = $order->closed_at !== null && $order->is_locked;
@endphp
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex, nofollow">
    <title>Servis dökümü {{ $order->tracking_no }}</title>
    @vite(['resources/css/app.css'])
    <style>
        body { font-size: 12px; background: #fff; }
        .osp-print { max-width: 190mm; margin: 0 auto; padding: 8mm 0; }
        @media print { .no-print { display: none !important; } @page { size: A4; margin: 10mm; } }
    </style>
</head>
<body>
<div class="osp-print">
    <div class="d-flex justify-content-between align-items-start border-bottom pb-2 mb-3">
        <div><div class="fw-bold">{{ $currentTenant->display_name }}</div><div>{{ $order->branch?->name }}</div></div>
        <div class="text-end">
            <h1 class="h5 mb-0">SERVİS DÖKÜMÜ</h1>
            <div class="fw-semibold">{{ $order->tracking_no }}{{ $order->revision_no > 0 ? ' (revizyon '.$order->revision_no.')' : '' }}</div>
            <div>{{ ($order->closed_at ?? now())->timezone($tz)->format('d.m.Y') }}</div>
            @unless ($final)<div class="fw-bold">TASLAK, tutar kesinleşmedi</div>@endunless
        </div>
    </div>
    <table class="table table-sm table-bordered mb-3">
        <tr><th style="width: 15%">Müşteri</th><td>{{ $order->customer?->display_name }} ({{ $order->customer?->customer_no }})</td><th style="width: 12%">Araç</th><td>{{ implode(' · ', array_filter([$order->vehicle?->plateForDisplay(), $order->vehicle?->description()])) }}</td></tr>
    </table>
    <table class="table table-sm table-bordered">
        <thead><tr><th>#</th><th>Tür</th><th>Açıklama</th><th class="text-end">Miktar</th><th class="text-end">Birim fiyat</th><th class="text-end">İndirim</th><th class="text-end">KDV</th><th class="text-end">Tutar (KDV dahil)</th></tr></thead>
        <tbody>
            @forelse ($order->items as $line)
                <tr>
                    <td>{{ $loop->iteration }}</td><td>{{ $line->line_type->label() }}</td>
                    <td>{{ $line->description }}{{ $line->status === \App\Modules\Service\Enums\LineStatus::Draft ? ' (onay bekliyor)' : '' }}</td>
                    <td class="text-end text-nowrap">{{ $line->quantityForDisplay() }}</td>
                    <td class="text-end text-nowrap">{{ $M::format((string) $line->unit_price) }}{{ $line->price_includes_vat ? '' : ' + KDV' }}</td>
                    <td class="text-end text-nowrap">{{ $D::isZero((string) $line->discount_amount) ? '' : $M::format((string) $line->discount_amount) }}</td>
                    <td class="text-end text-nowrap">%{{ $D::forDisplay((string) $line->vat_rate) }}</td>
                    <td class="text-end text-nowrap">{{ $M::format((string) $line->line_total) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-secondary">İş satırı yok.</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="d-flex justify-content-end">
        <table class="table table-sm" style="max-width: 80mm">
            <tr><td>Ara toplam (KDV dahil)</td><td class="text-end">{{ $M::format((string) $order->subtotal) }}</td></tr>
            <tr><td>İndirim</td><td class="text-end">{{ $M::format((string) $order->discount_total) }}</td></tr>
            <tr><td>KDV hariç tutar</td><td class="text-end">{{ $M::format($D::sub((string) $order->grand_total, (string) $order->vat_total, 2)) }}</td></tr>
            <tr><td>KDV</td><td class="text-end">{{ $M::format((string) $order->vat_total) }}</td></tr>
            <tr class="fw-bold"><td>Genel toplam</td><td class="text-end">{{ $M::format((string) $order->grand_total) }}</td></tr>
            <tr><td>Bu servise alınan tahsilat</td><td class="text-end">{{ $M::format($paid) }}</td></tr>
        </table>
    </div>
    <p class="small mb-0">Mali belge değildir. Fatura veya fiş yerine geçmez.</p>
    <div class="no-print text-center mt-4"><button type="button" class="btn btn-primary" data-print>Yazdır</button></div>
</div>
@vite(['resources/js/print.js'])
</body>
</html>
