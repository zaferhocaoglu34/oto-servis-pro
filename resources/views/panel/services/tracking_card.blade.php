<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Takip kartı {{ $order->tracking_no }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-white">
<div class="osp-track-card">
    <div class="fw-bold">{{ $currentTenant->display_name }}</div>
    <div class="small">{{ $contact['name'] }}@if ($contact['phone']) · {{ $contact['phone'] }}@endif</div>
    <img src="{{ $qr }}" alt="Servis takip karekodu">
    <div class="fw-bold fs-5">{{ $order->vehicle?->plateForDisplay() }}</div>
    <div>Takip no {{ $order->tracking_no }}</div>
    <div class="small mt-2">Aracınızın durumunu görmek için karekodu telefonunuzun kamerasıyla okutun.</div>
</div>
<div class="d-print-none text-center"><button type="button" class="btn btn-primary" data-print>Yazdır</button></div>
@vite(['resources/js/print.js'])
</body>
</html>
