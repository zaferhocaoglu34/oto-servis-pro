@extends('layouts.panel')

@section('title', 'Randevular')

@section('content')
    @php
        $tz = 'Europe/Istanbul';
        $step = $view === 'hafta' ? 7 : 1;
        $manage = \App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, ['randevu.yonet']) && ! $panelRestricted;
        $openService = \App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, ['servis.yonet']) && ! $panelRestricted;
    @endphp
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
        <div class="btn-group" role="group" aria-label="Tarih gezintisi">
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('panel.appointments.index', ['gorunum' => $view, 'tarih' => $start->copy()->subDays($step)->toDateString()]) }}">‹ Önceki</a>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('panel.appointments.index', ['gorunum' => $view]) }}">Bugün</a>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('panel.appointments.index', ['gorunum' => $view, 'tarih' => $start->copy()->addDays($step)->toDateString()]) }}">Sonraki ›</a>
        </div>
        <div class="fw-semibold">
            {{ $view === 'hafta' ? $start->format('d.m.Y').' – '.$start->copy()->addDays(6)->format('d.m.Y') : $day->translatedFormat('d F Y l') }}
        </div>
        <div class="d-flex gap-2">
            <ul class="nav nav-pills">
                <li class="nav-item"><a class="nav-link py-1 {{ $view === 'gun' ? 'active' : '' }}" href="{{ route('panel.appointments.index', ['gorunum' => 'gun', 'tarih' => $day->toDateString()]) }}">Gün</a></li>
                <li class="nav-item"><a class="nav-link py-1 {{ $view === 'hafta' ? 'active' : '' }}" href="{{ route('panel.appointments.index', ['gorunum' => 'hafta', 'tarih' => $day->toDateString()]) }}">Hafta</a></li>
            </ul>
            @if ($manage)
                <a href="{{ route('panel.appointments.create') }}" class="btn btn-sm btn-primary">+ Randevu</a>
            @endif
        </div>
    </div>

    <div class="row g-2 {{ $view === 'hafta' ? 'row-cols-1 row-cols-md-7' : 'row-cols-1' }}">
        @foreach ($days as $date)
            @php($items = $byDay->get($date->toDateString(), collect()))
            <div class="col">
                <div class="card h-100 {{ $date->isToday() ? 'border-primary' : '' }}">
                    <div class="card-header small py-1 d-flex justify-content-between">
                        <a href="{{ route('panel.appointments.index', ['gorunum' => 'gun', 'tarih' => $date->toDateString()]) }}" class="text-body">{{ $date->translatedFormat('D d.m') }}</a>
                        <span class="text-secondary">{{ $items->count() }}</span>
                    </div>
                    <div class="list-group list-group-flush small">
                        @forelse ($items as $appointment)
                            <div class="list-group-item px-2 {{ $appointment->status !== \App\Modules\Appointment\Enums\AppointmentStatus::Scheduled ? 'text-secondary' : '' }}">
                                <div class="d-flex justify-content-between">
                                    <strong>{{ $appointment->starts_at->timezone($tz)->format('H:i') }}</strong>
                                    @if ($appointment->status !== \App\Modules\Appointment\Enums\AppointmentStatus::Scheduled)
                                        <span class="badge text-bg-light">{{ $appointment->status->label() }}</span>
                                    @endif
                                </div>
                                <div>{{ $appointment->vehicle?->plateForDisplay() }}</div>
                                <div class="text-truncate">{{ $appointment->contactLabel() }}{{ $appointment->contact_phone ? ' · '.$appointment->contact_phone : '' }}</div>
                                @if ($appointment->requested_work)<div class="text-secondary text-truncate" title="{{ $appointment->requested_work }}">{{ $appointment->requested_work }}</div>@endif
                                @if ($appointment->assignee)<div class="text-secondary">{{ $appointment->assignee->fullName() }}</div>@endif
                                @if ($appointment->serviceOrder)
                                    <a href="{{ route('panel.services.show', $appointment->serviceOrder) }}">{{ $appointment->serviceOrder->tracking_no }}</a>
                                @elseif ($appointment->status === \App\Modules\Appointment\Enums\AppointmentStatus::Scheduled)
                                    <div class="d-flex flex-wrap gap-2 mt-1">
                                        @if ($openService)
                                            <a href="{{ route('panel.services.create', ['randevu' => $appointment->id]) }}" class="btn btn-sm btn-outline-primary py-0">Servis aç</a>
                                        @endif
                                        @if ($manage)
                                            <a href="{{ route('panel.appointments.edit', $appointment) }}" class="btn btn-sm btn-link p-0">Düzenle</a>
                                            <form method="POST" action="{{ route('panel.appointments.status', $appointment) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" name="status" value="no_show" class="btn btn-sm btn-link p-0 text-secondary">Gelmedi</button>
                                                <button type="submit" name="status" value="cancelled" class="btn btn-sm btn-link p-0 text-danger">İptal</button>
                                            </form>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @empty
                            <div class="list-group-item px-2 text-secondary">—</div>
                        @endforelse
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <p class="small text-secondary mt-2">Kayıtsız araç için randevu iletişim bilgisiyle alınır; servis açarken araç ve müşteri kaydedilir.</p>
@endsection
