@extends('layouts.panel')

@section('title', $vehicle->plateForDisplay())

@section('content')
    @php($canManage = \App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, ['arac.yonet']))
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-3">
        <div class="small text-secondary">{{ $vehicle->description() ?: 'Marka/model girilmemiş' }}</div>
        @if ($canManage)
            <a href="{{ route('panel.vehicles.edit', $vehicle) }}" class="btn btn-outline-secondary">Düzenle</a>
        @endif
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card mb-3">
                <div class="card-header">Bilgiler</div>
                <div class="card-body">
                    <dl class="row mb-0 small">
                        <dt class="col-sm-4">Sahibi</dt>
                        <dd class="col-sm-8">
                            @if ($vehicle->customer)
                                <a href="{{ route('panel.customers.show', $vehicle->customer) }}">{{ $vehicle->customer->display_name }}</a>
                                <span class="text-secondary">· {{ $vehicle->customer->customer_no }}</span>
                            @endif
                        </dd>
                        <dt class="col-sm-4">Şasi no</dt><dd class="col-sm-8">{{ $vehicle->vin ?: '—' }}</dd>
                        <dt class="col-sm-4">Motor no</dt><dd class="col-sm-8">{{ $vehicle->engine_no ?: '—' }}</dd>
                        <dt class="col-sm-4">Yakıt / vites</dt><dd class="col-sm-8">{{ $vehicle->fuel_type?->label() ?? '—' }} · {{ $vehicle->transmission?->label() ?? '—' }}</dd>
                        <dt class="col-sm-4">Renk</dt><dd class="col-sm-8">{{ $vehicle->color ?: '—' }}</dd>
                        <dt class="col-sm-4">Kilometre</dt><dd class="col-sm-8">{{ $vehicle->current_km !== null ? number_format($vehicle->current_km, 0, ',', '.').' km' : '—' }}</dd>
                        @if ($vehicle->notes)
                            <dt class="col-sm-4">Not</dt><dd class="col-sm-8" style="white-space: pre-line">{{ $vehicle->notes }}</dd>
                        @endif
                    </dl>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header">Kilometre geçmişi</div>
                <ul class="list-group list-group-flush small">
                    @forelse ($vehicle->kmLogs as $log)
                        <li class="list-group-item d-flex justify-content-between">
                            <span>{{ number_format($log->km, 0, ',', '.') }} km
                                @if ($log->is_rollback_warning)<span class="badge text-bg-warning ms-1">Geri km</span>@endif
                            </span>
                            <span class="text-secondary">{{ $log->recorded_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}{{ $log->recorder ? ' · '.$log->recorder->fullName() : '' }}</span>
                        </li>
                    @empty
                        <li class="list-group-item text-secondary">Kilometre kaydı yok.</li>
                    @endforelse
                </ul>
            </div>

            @include('panel.services._history', [
                'orders' => \App\Modules\Service\Support\ServiceHistory::forVehicle($currentEmployee, $vehicle->id),
                'newUrl' => $vehicle->trashed() ? null : route('panel.services.create', ['arac' => $vehicle->uuid]),
            ])
        </div>

        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-header">Sahiplik geçmişi</div>
                <ul class="list-group list-group-flush small">
                    @foreach ($vehicle->ownerships as $ownership)
                        <li class="list-group-item">
                            {{ $ownership->customer?->display_name }} <span class="text-secondary">({{ $ownership->customer?->customer_no }})</span>
                            <div class="text-secondary">
                                {{ $ownership->started_at->timezone('Europe/Istanbul')->format('d.m.Y') }} –
                                {{ $ownership->ended_at ? $ownership->ended_at->timezone('Europe/Istanbul')->format('d.m.Y') : 'bugün' }}
                                {{ $ownership->note ? '· '.$ownership->note : '' }}
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>

            @if ($canManage)
                <div class="card mb-3">
                    <div class="card-header">Sahibini değiştir</div>
                    <form method="POST" action="{{ route('panel.vehicles.transfer', $vehicle) }}" class="card-body small" novalidate>
                        @csrf
                        <p class="mb-2">Araç satıldıysa yeni sahibi seçin. Geçmiş servisler eski sahibin kaydında kalır.</p>
                        <div class="position-relative mb-2" data-customer-lookup="{{ route('panel.customers.lookup') }}">
                            <input type="hidden" name="customer_id" value="{{ old('customer_id') }}" data-lookup-value>
                            <input type="search" class="form-control form-control-sm @error('customer_id') is-invalid @enderror" placeholder="Yeni sahip: ad, telefon veya müşteri no" autocomplete="off" data-lookup-input aria-label="Yeni sahip ara">
                            @error('customer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="list-group shadow-sm osp-lookup-results" data-lookup-results></div>
                        </div>
                        <input name="note" class="form-control form-control-sm mb-2" placeholder="Not (isteğe bağlı, örn. satış)" maxlength="255">
                        <button class="btn btn-sm btn-primary">Devret</button>
                    </form>
                </div>
                <form method="POST" action="{{ route('panel.vehicles.destroy', $vehicle) }}" class="text-end">
                    @csrf @method('DELETE')
                    <button class="btn btn-sm btn-outline-danger">Aracı sil</button>
                </form>
            @endif
        </div>
    </div>
@endsection
