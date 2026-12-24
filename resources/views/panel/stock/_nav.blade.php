@php
    $stockLinks = [
        ['Ürünler', 'panel.stock.products.index', 'panel.stock.products.*', ['stok.goruntule']],
        ['Kritik stok', 'panel.stock.products.critical', 'panel.stock.products.critical', ['stok.goruntule']],
        ['Hareketler', 'panel.stock.movements.index', 'panel.stock.movements.*', ['stok.goruntule']],
        ['Depolar', 'panel.stock.warehouses.index', 'panel.stock.warehouses.*', ['stok.goruntule']],
        ['Alış faturaları', 'panel.stock.purchases.index', 'panel.stock.purchases.*', ['stok.yonet', 'maliyet.goruntule']],
        ['Tedarikçiler', 'panel.stock.suppliers.index', 'panel.stock.suppliers.*', ['stok.yonet']],
        ['Transferler', 'panel.stock.transfers.index', 'panel.stock.transfers.*', ['stok.yonet']],
        ['Sayımlar', 'panel.stock.counts.index', 'panel.stock.counts.*', ['stok.sayim']],
    ];
@endphp
<ul class="nav nav-tabs mb-3 small">
    @foreach ($stockLinks as [$label, $route, $active, $permissions])
        @php($allowed = collect($permissions)->every(fn ($p) => \App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, [$p])))
        @if ($allowed)
            @php($isActive = $route === 'panel.stock.products.index' ? request()->routeIs('panel.stock.products.*') && ! request()->routeIs('panel.stock.products.critical') : request()->routeIs($active))
            <li class="nav-item"><a class="nav-link {{ $isActive ? 'active' : '' }}" href="{{ route($route) }}">{{ $label }}</a></li>
        @endif
    @endforeach
</ul>
