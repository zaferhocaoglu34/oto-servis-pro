@php
    $tz = 'Europe/Istanbul';
    $marks = [];
    foreach ($order->inspection?->damage_marks ?? [] as $mark) {
        $marks[$mark['zone']][] = $mark['type'];
    }
@endphp
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex, nofollow">
    <title>İş emri {{ $order->tracking_no }}</title>
    @vite(['resources/css/app.css'])
    <style>
        body { font-size: 12px; background: #fff; }
        .osp-print { max-width: 190mm; margin: 0 auto; padding: 8mm 0; }
        .osp-print h1 { font-size: 18px; }
        .osp-print .osp-car { max-width: 120px; }
        .osp-sign { height: 22mm; border-bottom: 1px solid #000; }
        @media print { .no-print { display: none !important; } @page { size: A4; margin: 10mm; } }
    </style>
</head>
<body>
<div class="osp-print">
    <div class="d-flex justify-content-between align-items-start border-bottom pb-2 mb-3">
        <div>
            <div class="fw-bold">{{ $currentTenant->display_name }}</div>
            <div>{{ $order->branch?->name }}</div>
        </div>
        <div class="text-end">
            <h1 class="mb-0">İŞ EMRİ</h1>
            <div class="fw-semibold">{{ $order->tracking_no }}</div>
            <div>{{ $order->received_at->timezone($tz)->format('d.m.Y H:i') }}</div>
        </div>
    </div>

    <table class="table table-sm table-bordered mb-3">
        <tr>
            <th style="width: 18%">Müşteri</th><td>{{ $order->customer?->display_name }} ({{ $order->customer?->customer_no }})</td>
            <th style="width: 15%">Telefon</th><td>{{ $order->customer?->phoneForDisplay() }}</td>
        </tr>
        <tr>
            <th>Araç</th><td>{{ $order->vehicle?->plateForDisplay() }} · {{ $order->vehicle?->description() }}</td>
            <th>Giriş km</th><td>{{ $order->intake_km !== null ? number_format($order->intake_km, 0, ',', '.') : '—' }}</td>
        </tr>
        <tr>
            <th>Şasi no</th><td>{{ $order->vehicle?->vin ?: '—' }}</td>
            <th>Tahmini teslim</th><td>{{ $order->promised_at?->timezone($tz)->format('d.m.Y H:i') ?? '—' }}</td>
        </tr>
        <tr><th>Danışman</th><td colspan="3">{{ $order->advisor?->fullName() ?? '—' }}</td></tr>
        <tr><th>Şikayet</th><td colspan="3" style="white-space: pre-line">{{ $order->complaint }}</td></tr>
        @if ($order->diagnosis)<tr><th>Arıza tespiti</th><td colspan="3" style="white-space: pre-line">{{ $order->diagnosis }}</td></tr>@endif
    </table>

    <table class="table table-sm table-bordered mb-3">
        <thead><tr><th style="width: 5%">#</th><th style="width: 12%">Tür</th><th>Açıklama</th><th style="width: 10%" class="text-end">Miktar</th><th style="width: 20%">Teknisyen</th><th style="width: 12%">Durum</th></tr></thead>
        <tbody>
            @forelse ($order->items as $line)
                <tr>
                    <td>{{ $loop->iteration }}</td><td>{{ $line->line_type->label() }}</td><td>{{ $line->description }}</td>
                    <td class="text-end">{{ $line->quantityForDisplay() }}</td><td>{{ $line->technician?->fullName() }}</td><td>{{ $line->status->label() }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-secondary">İş satırı yok.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="row mb-3">
        <div class="col-4">@include('panel.services._vehicle_diagram', ['marks' => $marks, 'interactive' => false])</div>
        <div class="col-8">
            <div><strong>Yakıt:</strong> {{ $order->inspection?->fuel_level !== null ? $order->inspection->fuel_level.'/8' : '—' }}</div>
            <div><strong>Araçta bırakılan eşyalar:</strong> {{ $order->inspection?->items_left ?: '—' }}</div>
            <div class="mt-2"><strong>Hasarlar:</strong>
                @forelse ($order->inspection?->damage_marks ?? [] as $mark)
                    {{ $damageZones[$mark['zone']] ?? $mark['zone'] }} ({{ $damageTypes[$mark['type']] ?? $mark['type'] }}){{ $loop->last ? '' : ',' }}
                @empty
                    işaretlenmedi
                @endforelse
            </div>
            <p class="mt-3 mb-0 small">Aracımı yukarıdaki durumda teslim ettim. Fiyat bilgisi müşteri onayından sonra servis fişinde yer alır.</p>
        </div>
    </div>

    <div class="row mt-4">
        <div class="col-6"><div class="osp-sign"></div><div class="text-center">Müşteri imzası</div></div>
        <div class="col-6"><div class="osp-sign"></div><div class="text-center">Servis danışmanı</div></div>
    </div>

    <div class="no-print text-center mt-4"><button type="button" class="btn btn-primary" data-print>Yazdır</button></div>
</div>
@vite(['resources/js/print.js'])
</body>
</html>
