@extends('layouts.panel')

@section('title', 'Arama')

@section('content')
    @if (mb_strlen($term) < 2)
        <p class="text-secondary">Aramak için en az 2 karakter yazın: plaka (34AB), müşteri adı, telefonun son 4 hanesi, müşteri no (M-000123), TC kimlik no veya şasi no.</p>
    @else
        <p class="small text-secondary">“{{ $term }}” için sonuçlar (her grupta en fazla 10).</p>
        <div class="row g-3">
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
