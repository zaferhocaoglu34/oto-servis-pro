@extends('layouts.panel')

@section('title', 'Servis')

@section('content')
    @php($tz = 'Europe/Istanbul')
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
        <ul class="nav nav-pills">
            <li class="nav-item"><a class="nav-link {{ $view === 'pano' ? 'active' : '' }}" href="{{ route('panel.services.index', ['gorunum' => 'pano', 'q' => $filters['q'] ?? null]) }}">Durum panosu</a></li>
            <li class="nav-item"><a class="nav-link {{ $view === 'tablo' ? 'active' : '' }}" href="{{ route('panel.services.index', ['gorunum' => 'tablo', 'q' => $filters['q'] ?? null]) }}">Liste</a></li>
        </ul>
        <form method="GET" action="{{ route('panel.services.index') }}" class="d-flex flex-wrap gap-2 align-items-center">
            <input type="hidden" name="gorunum" value="{{ $view }}">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Takip no veya plaka" aria-label="Servis ara" maxlength="50">
            @if ($view === 'tablo')
                <select name="durum" class="form-select form-select-sm" aria-label="Durum">
                    <option value="">Tüm durumlar</option>
                    @foreach (\App\Modules\Service\Enums\ServiceStatus::cases() as $status)
                        <option value="{{ $status->value }}" @selected(($filters['durum'] ?? null) === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
                <div class="form-check text-nowrap">
                    <input class="form-check-input" type="checkbox" name="kapali" value="1" id="kapali" @checked(request()->boolean('kapali'))>
                    <label class="form-check-label small" for="kapali">Kapananlar dahil</label>
                </div>
            @endif
            <button type="submit" class="btn btn-sm btn-outline-secondary">Ara</button>
        </form>
    </div>

    @if ($view === 'pano')
        <div class="osp-board d-flex gap-3 overflow-auto pb-2">
            @foreach ($columns as $status => $orders)
                @php($statusEnum = \App\Modules\Service\Enums\ServiceStatus::from($status))
                <section class="osp-board-column flex-shrink-0" aria-label="{{ $statusEnum->label() }}">
                    <h2 class="h6 d-flex justify-content-between">
                        <span>{{ $statusEnum->label() }}</span>
                        <span class="badge text-bg-{{ $statusEnum->badge() }}">{{ $orders->count() }}</span>
                    </h2>
                    @foreach ($orders as $order)
                        <a href="{{ route('panel.services.show', $order) }}" class="card card-body p-2 mb-2 text-decoration-none text-body small">
                            <div class="d-flex justify-content-between">
                                <strong>{{ $order->vehicle?->plateForDisplay() }}</strong>
                                @if ($order->priority === \App\Modules\Service\Enums\ServicePriority::Urgent)<span class="badge text-bg-danger">Acil</span>@endif
                            </div>
                            <div class="text-secondary">{{ $order->tracking_no }} · {{ $order->vehicle?->description() }}</div>
                            <div class="text-truncate">{{ $order->customer?->display_name }}</div>
                            <div class="text-secondary">
                                {{ $order->received_at->timezone($tz)->format('d.m H:i') }}
                                @if ($order->promised_at)
                                    · teslim <span class="{{ $order->promised_at->isPast() ? 'text-danger fw-semibold' : '' }}">{{ $order->promised_at->timezone($tz)->format('d.m H:i') }}</span>
                                @endif
                            </div>
                        </a>
                    @endforeach
                </section>
            @endforeach
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead><tr><th>Takip no</th><th>Plaka</th><th>Müşteri</th><th>Kabul</th><th>Durum</th><th>Danışman</th><th>Şube</th></tr></thead>
                    <tbody>
                        @forelse ($orders as $order)
                            <tr>
                                <td><a href="{{ route('panel.services.show', $order) }}">{{ $order->tracking_no }}</a></td>
                                <td>{{ $order->vehicle?->plateForDisplay() }}</td>
                                <td>{{ $order->customer?->display_name }}</td>
                                <td>{{ $order->received_at->timezone($tz)->format('d.m.Y H:i') }}</td>
                                <td><span class="badge text-bg-{{ $order->status->badge() }}">{{ $order->status->label() }}</span></td>
                                <td>{{ $order->advisor?->fullName() }}</td>
                                <td>{{ $order->branch?->name }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-secondary">Servis kaydı bulunamadı.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $orders->links() }}</div>
    @endif
@endsection
