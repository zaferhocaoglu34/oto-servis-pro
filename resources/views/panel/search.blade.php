@extends('layouts.panel')

@section('title', 'Arama')

@section('content')
    @if (mb_strlen($term) < 2 && ! ctype_digit($term))
        <p class="text-secondary">Aramak için en az 2 karakter yazın: plaka (34AB), müşteri adı, telefonun son 4 hanesi, müşteri no (M-000123), TC kimlik no, şasi no, servis takip no (S2026-000123 ya da yalnız 123), stok kodu, barkod veya OEM no.</p>
    @else
        <p class="small text-secondary">“{{ $term }}” için sonuçlar (her grupta en fazla 10).</p>
        <div class="row g-3">
            @if ($services->isNotEmpty())
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">Servisler</div>
                        <div class="list-group list-group-flush">
                            @foreach ($services as $order)
                                <a href="{{ route('panel.services.show', $order) }}" class="list-group-item list-group-item-action">
                                    <span class="fw-semibold">{{ $order->tracking_no }}</span>
                                    <span class="small text-secondary">· {{ $order->vehicle?->plateForDisplay() }} · {{ $order->status->label() }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
            @if ($products->isNotEmpty())
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">Ürünler</div>
                        <div class="list-group list-group-flush">
                            @foreach ($products as $product)
                                <a href="{{ route('panel.stock.products.show', $product) }}" class="list-group-item list-group-item-action">
                                    <span class="fw-semibold">{{ $product->sku }}</span>
                                    <span class="small text-secondary">· {{ $product->name }}{{ $product->oem_no ? ' · OEM '.$product->oem_no : '' }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">Araçlar</div>
                    <div class="list-group list-group-flush">
                        @forelse ($vehicles as $vehicle)
                            <a href="{{ route('panel.vehicles.show', $vehicle) }}" class="list-group-item list-group-item-action">
                                <span class="fw-semibold">{{ $vehicle->plateForDisplay() }}</span>
                                <span class="small text-secondary">· {{ $vehicle->description() ?: '—' }} · {{ $vehicle->customer?->display_name }}</span>
                            </a>
                        @empty
                            <div class="list-group-item small text-secondary">Araç bulunamadı.</div>
                        @endforelse
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">Müşteriler</div>
                    <div class="list-group list-group-flush">
                        @forelse ($customers as $customer)
                            <a href="{{ route('panel.customers.show', $customer) }}" class="list-group-item list-group-item-action">
                                {{ $customer->display_name }}
                                <span class="small text-secondary">· {{ $customer->customer_no }} {{ $customer->phoneForDisplay() ? '· '.$customer->phoneForDisplay() : '' }}</span>
                            </a>
                        @empty
                            <div class="list-group-item small text-secondary">Müşteri bulunamadı.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection
