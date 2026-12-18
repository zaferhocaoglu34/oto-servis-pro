<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · Süper Admin · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<div class="d-lg-flex">
    <nav class="osp-sidebar bg-dark text-white p-3">
        <div class="fw-semibold mb-4">{{ config('app.name') }}<span class="d-block small text-white-50">Süper Admin</span></div>
        <ul class="nav nav-pills flex-column gap-1">
            <li class="nav-item"><a class="nav-link text-white {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">Genel bakış</a></li>
            <li class="nav-item"><a class="nav-link text-white {{ request()->routeIs('admin.tenants.*') ? 'active' : '' }}" href="{{ route('admin.tenants.index') }}">İşletmeler</a></li>
            <li class="nav-item"><a class="nav-link text-white {{ request()->routeIs('admin.registrations.*') ? 'active' : '' }}" href="{{ route('admin.registrations.index') }}">Kayıt talepleri</a></li>
            {{-- Abonelik, Destek ve Sistem menüleri ilgili aşamalarda eklenecek. --}}
        </ul>
    </nav>
    <div class="flex-grow-1">
        <header class="d-flex justify-content-between align-items-center bg-white border-bottom px-4 py-2">
            <span class="fw-semibold">@yield('title')</span>
            <form method="POST" action="{{ route('admin.logout') }}" class="d-flex align-items-center gap-3">
                @csrf
                <span class="small text-secondary">{{ auth('admin')->user()->name }}</span>
                <button type="submit" class="btn btn-sm btn-outline-secondary">Çıkış</button>
            </form>
        </header>
        <main class="p-4">
            @if (session('status'))
                <div class="alert alert-success" role="status">{{ session('status') }}</div>
            @endif
            @if ($errors->has('tenant'))
                <div class="alert alert-danger" role="alert">{{ $errors->first('tenant') }}</div>
            @endif
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
