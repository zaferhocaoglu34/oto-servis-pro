@extends('layouts.admin')

@section('title', 'Genel bakış')

@section('content')
    <div class="row g-3">
        @foreach ([
            ['Aktif işletme', $activeTenants],
            ['Denemedeki abonelik', $trialingSubscriptions],
            ['Askıdaki işletme', $suspendedTenants],
            ['Kurulum hatası', $provisionFailed],
            ['Açık destek talebi', $openTickets],
        ] as [$label, $value])
            <div class="col-6 col-md-4 col-xl">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="small text-secondary">{{ $label }}</div>
                        <div class="fs-3 fw-semibold">{{ number_format($value, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
