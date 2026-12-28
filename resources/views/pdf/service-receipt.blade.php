@php
    $M = \App\Modules\Core\Support\Money::class;
    $D = \App\Modules\Core\Support\Decimal::class;
    $tz = 'Europe/Istanbul';
@endphp
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <title>Servis fişi {{ $order->tracking_no }}</title>
    <style>
        @page { margin: 14mm 12mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9px; color: #212529; }
        h1 { font-size: 15px; margin: 0 0 2px; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; }
        .right { text-align: right; }
        .nowrap { white-space: nowrap; }
        .name { font-size: 13px; font-weight: bold; }
        .head { border-bottom: 1px solid #212529; margin-bottom: 10px; }
        .head td { padding-bottom: 8px; }
        .info { margin-bottom: 12px; }
        .info td, .info th { padding: 2px 6px 2px 0; }
        .info th { width: 80px; color: #495057; }
        .lines th { border-bottom: 1px solid #212529; padding: 4px 5px; }
        .lines td { border-bottom: 1px solid #dee2e6; padding: 4px 5px; }
        .lines .right { text-align: right; }
        .lines tr { page-break-inside: avoid; }
        .totals { width: 260px; margin: 10px 0 0 auto; page-break-inside: avoid; }
        .totals td { padding: 2px 5px; }
        .totals .grand td { border-top: 1px solid #212529; font-size: 11px; font-weight: bold; padding-top: 5px; }
        .note { margin-top: 18px; color: #495057; }
    </style>
</head>
<body>
<table class="head"><tr>
    <td>
        <div class="name">{{ $businessName }}</div>
        <div>{{ $order->branch?->name }}</div>
        @if ($branchAddress)<div>{{ $branchAddress }}</div>@endif
        @if ($order->branch?->phone)<div>{{ $order->branch->phone }}</div>@endif
    </td>
    <td class="right">
        <h1>SERVİS FİŞİ</h1>
        <div><strong>{{ $order->tracking_no }}</strong>{{ $order->revision_no > 0 ? ' (revizyon '.$order->revision_no.')' : '' }}</div>
        <div>{{ $order->closed_at->timezone($tz)->format('d.m.Y') }}</div>
    </td>
</tr></table>
<table class="info">
    @if ($customer)<tr><th>Müşteri</th><td>{{ $customer->display_name }} ({{ $customer->customer_no }})</td></tr>@endif
    <tr><th>Araç</th><td>{{ implode(' · ', array_filter([$order->vehicle?->plateForDisplay(), $order->vehicle?->description()])) }}</td></tr>
    @if ($order->delivered_at)<tr><th>Teslim</th><td>{{ $order->delivered_at->timezone($tz)->format('d.m.Y H:i') }}</td></tr>@endif
</table>
<table class="lines">
    <thead><tr><th>#</th><th>Açıklama</th><th class="right">Miktar</th><th class="right">Birim fiyat</th><th class="right">İndirim</th><th class="right">KDV</th><th class="right">Tutar (KDV dahil)</th></tr></thead>
    <tbody>
        @foreach ($order->items as $line)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $line->description }}</td>
                <td class="right nowrap">{{ trim($line->quantityForDisplay().' '.($line->unit?->name ?? $line->product?->unit?->name ?? '')) }}</td>
                <td class="right nowrap">{{ $M::format((string) $line->unit_price) }}{{ $line->price_includes_vat ? '' : ' + KDV' }}</td>
                <td class="right nowrap">{{ $D::isZero((string) $line->discount_amount) ? '' : $M::format((string) $line->discount_amount) }}</td>
                <td class="right nowrap">%{{ $D::forDisplay((string) $line->vat_rate) }}</td>
                <td class="right nowrap">{{ $M::format((string) $line->line_total) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<table class="totals">
    <tr><td>Ara toplam (KDV dahil)</td><td class="right nowrap">{{ $M::format((string) $order->subtotal) }}</td></tr>
    @unless ($D::isZero((string) $order->discount_total))<tr><td>İndirim</td><td class="right nowrap">{{ $M::format((string) $order->discount_total) }}</td></tr>@endunless
    <tr><td>KDV hariç tutar</td><td class="right nowrap">{{ $M::format($D::sub((string) $order->grand_total, (string) $order->vat_total, 2)) }}</td></tr>
    <tr><td>KDV</td><td class="right nowrap">{{ $M::format((string) $order->vat_total) }}</td></tr>
    <tr class="grand"><td>Genel toplam</td><td class="right nowrap">{{ $M::format((string) $order->grand_total) }}</td></tr>
    <tr><td>Bu servise alınan ödeme</td><td class="right nowrap">{{ $M::format($paid) }}</td></tr>
</table>
<p class="note">Mali belge değildir. Fatura veya fiş yerine geçmez.</p>
</body>
</html>
