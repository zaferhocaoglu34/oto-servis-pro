<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="d-flex align-items-center min-vh-100">
    <main class="container">
        <div class="card shadow-sm mx-auto osp-auth-card">
            <div class="card-body p-4">
                <h1 class="h5 mb-1">{{ config('app.name') }}</h1>
                <p class="text-secondary small mb-4">Platform yönetimi</p>
                @yield('content')
            </div>
        </div>
    </main>
</body>
</html>
