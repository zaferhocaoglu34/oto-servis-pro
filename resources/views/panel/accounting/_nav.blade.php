@php($allows = fn (string $p) => \App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, [$p]))
<ul class="nav nav-tabs mb-3 small">
    <li class="nav-item"><a class="nav-link {{ ($tab ?? '') === 'customer' ? 'active' : '' }}" href="{{ route('panel.accounting.index') }}">Müşteriler</a></li>
    @if ($allows('maliyet.goruntule'))
        <li class="nav-item"><a class="nav-link {{ ($tab ?? '') === 'supplier' ? 'active' : '' }}" href="{{ route('panel.accounting.index', ['tur' => 'supplier']) }}">Tedarikçiler</a></li>
    @endif
    @if ($allows('cari.odeme'))
        <li class="nav-item"><a class="nav-link {{ ($tab ?? '') === 'cash' ? 'active' : '' }}" href="{{ route('panel.accounting.cash.index') }}">Kasa, banka ve POS</a></li>
    @endif
</ul>
