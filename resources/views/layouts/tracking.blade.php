{{-- Müşteri takip sayfası (Aşama 9): betik, satır içi stil ve üçüncü taraf kaynak yok; bağlantı başka siteye sızmaz. --}}
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title', 'Servis takibi') · {{ $currentTenant->display_name }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-light">
    <main class="osp-track">
        <header class="mb-3">
            <div class="fs-5 fw-bold">{{ $currentTenant->display_name }}</div>
            @hasSection('branch')<div class="text-secondary">@yield('branch')</div>@endif
        </header>
        @yield('content')
    </main>
</body>
</html>
