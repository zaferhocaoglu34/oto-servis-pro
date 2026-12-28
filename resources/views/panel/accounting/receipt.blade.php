@php
    $M = \App\Modules\Core\Support\Money::class;
    $in = $payment->direction === \App\Modules\Accounting\Enums\PaymentDirection::In;
    $cancelled = $payment->status === \App\Modules\Accounting\Enums\PaymentStatus::Cancelled;
@endphp
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $payment->label() }} {{ $payment->payment_no }}</title>
    @vite(['resources/css/app.css'])
    <style>
        body { font-size: 13px; background: #fff; }
        .osp-print { max-width: 150mm; margin: 0 auto; padding: 8mm 0; }
        .osp-sign { height: 18mm; border-bottom: 1px solid #000; }
        @media print { .no-print { display: none !important; } @page { size: A5 landscape; margin: 8mm; } }
    </style>
</head>
<body>
<div class="osp-print">
    <div class="d-flex justify-content-between align-items-start border-bottom pb-2 mb-3">
        <div><div class="fw-bold">{{ $currentTenant->display_name }}</div><div>{{ $payment->cashAccount?->branch?->name }}</div></div>
        <div class="text-end">
            <h1 class="h5 mb-0">{{ $in ? 'TAHSİLAT MAKBUZU' : 'ÖDEME MAKBUZU' }}</h1>
            <div class="fw-semibold">{{ $payment->payment_no }}</div>
            <div>{{ $payment->paid_at->timezone('Europe/Istanbul')->format('d.m.Y') }}</div>
        </div>
    </div>
    @if ($cancelled)<div class="border border-danger text-danger text-center fw-bold fs-4 mb-3">İPTAL</div>@endif
    <table class="table table-sm table-bordered">
        <tr><th style="width: 30%">{{ $in ? 'Kimden alındı' : 'Kime ödendi' }}</th><td>{{ $payment->account?->name }} ({{ $payment->account?->code }})</td></tr>
        <tr><th>Tutar</th><td class="fw-bold fs-5">{{ $M::format((string) $payment->amount) }}</td></tr>
        <tr><th>Ödeme şekli</th><td>{{ $payment->method->label() }}</td></tr>
        @if ($payment->serviceOrder)<tr><th>Servis</th><td>{{ $payment->serviceOrder->tracking_no }} · {{ $payment->serviceOrder->vehicle?->plateForDisplay() }}</td></tr>@endif
        @if ($payment->description)<tr><th>Açıklama</th><td>{{ $payment->description }}</td></tr>@endif
        <tr><th>İşlemi yapan</th><td>{{ $payment->creator?->fullName() }}</td></tr>
    </table>
    <div class="row mt-4">
        <div class="col-6"><div class="osp-sign"></div><div class="text-center">Teslim eden</div></div>
        <div class="col-6"><div class="osp-sign"></div><div class="text-center">Teslim alan</div></div>
    </div>
    <p class="small text-secondary mt-3 mb-0">Mali belge değildir.</p>
    <div class="no-print text-center mt-4"><button type="button" class="btn btn-primary" data-print>Yazdır</button></div>
</div>
@vite(['resources/js/print.js'])
</body>
</html>
