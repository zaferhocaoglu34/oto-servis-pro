<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · {{ $currentTenant->display_name }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<div class="d-lg-flex">
    <nav class="osp-sidebar bg-dark text-white p-3" aria-label="Ana menü">
        <div class="fw-semibold mb-4">{{ $currentTenant->display_name }}<span class="d-block small text-white-50">{{ config('app.name') }}</span></div>
        @foreach (\App\Modules\Panel\Support\PanelMenu::for($currentEmployee) as $section)
            @if ($section['label'] !== '')
                <div class="text-uppercase small text-white-50 mt-3 mb-1">{{ $section['label'] }}</div>
            @endif
            <ul class="nav nav-pills flex-column gap-1">
                @foreach ($section['items'] as $item)
                    <li class="nav-item">
                        @if ($item['route'])
                            <a class="nav-link text-white {{ request()->routeIs($item['active']) ? 'active' : '' }}" href="{{ route($item['route']) }}">{{ $item['label'] }}</a>
                        @else
                            <span class="nav-link text-white-50 d-flex justify-content-between" aria-disabled="true">{{ $item['label'] }} <span class="badge text-bg-secondary">Yakında</span></span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endforeach
    </nav>
    <div class="flex-grow-1">
        <header class="d-flex flex-wrap gap-2 justify-content-between align-items-center bg-white border-bottom px-4 py-2">
            <span class="fw-semibold">@yield('title')</span>
            @if (\App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, ['musteri.goruntule', 'arac.goruntule', 'servis.goruntule', 'servis.atanan', 'stok.goruntule']))
                <form method="GET" action="{{ route('panel.search') }}" class="flex-grow-1 mx-lg-4 osp-search" role="search">
                    <input type="search" name="q" value="{{ request()->routeIs('panel.search') ? request('q') : '' }}" class="form-control form-control-sm"
                           placeholder="Plaka, müşteri, telefon, servis takip no, stok kodu veya barkod" aria-label="Genel arama" minlength="2" maxlength="100" autocomplete="off">
                </form>
            @endif
            <div class="d-flex align-items-center gap-3">
                @if (\App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, ['servis.yonet']) && ! $panelRestricted)
                    <a href="{{ route('panel.services.create') }}" class="btn btn-sm btn-primary">+ Yeni servis</a>
                @endif
                @php($switchable = \App\Modules\Panel\Support\PanelAccess::seesAllBranches($currentEmployee)
                    ? \App\Modules\Core\Models\Branch::query()->where('is_active', true)->orderBy('name')->get()
                    : $currentEmployee->branches()->where('is_active', true)->orderBy('name')->get())
                @if ($switchable->count() > 1)
                    <form method="POST" action="{{ route('panel.branch.switch') }}" class="d-flex">
                        @csrf
                        <select name="branch_id" class="form-select form-select-sm" aria-label="Şube" onchange="this.form.submit()">
                            @foreach ($switchable as $branch)
                                <option value="{{ $branch->id }}" @selected($currentBranch?->id === $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </form>
                @elseif ($currentBranch)
                    <span class="small text-secondary">{{ $currentBranch->name }}</span>
                @endif
                <a href="{{ route('panel.profile.edit') }}" class="small">{{ $currentEmployee->fullName() }}</a>
                <form method="POST" action="{{ route('panel.logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-secondary">Çıkış</button>
                </form>
            </div>
        </header>
        <main class="p-4">
            @if ($panelRestricted)
                <div class="alert alert-warning" role="alert">İşletme hesabı {{ $currentTenant->status === \App\Modules\Platform\Enums\TenantStatus::Suspended ? 'askıya alındı' : 'iptal edildi' }}. Panel salt okunur; değişiklik yapılamaz.</div>
            @endif
            @if (session('status'))
                <div class="alert alert-success" role="status">{{ session('status') }}</div>
            @endif
            @if (session('warning'))
                <div class="alert alert-warning" role="alert">{{ session('warning') }}</div>
            @endif
            @foreach (['staff', 'role', 'customer', 'form', 'service', 'line', 'file', 'approval'] as $key)
                @error($key)<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
            @endforeach
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
