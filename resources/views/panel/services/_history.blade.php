{{-- Servis geçmişi kartı. $orders null ise personelin servis izni yoktur ve kart gösterilmez. --}}
@if ($orders !== null)
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Servis geçmişi</span>
            @if (! empty($newUrl) && \App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, ['servis.yonet']) && ! $panelRestricted)
                <a href="{{ $newUrl }}" class="btn btn-sm btn-outline-primary">+ Servis aç</a>
            @endif
        </div>
        <div class="list-group list-group-flush small">
            @forelse ($orders as $order)
                <a href="{{ route('panel.services.show', $order) }}" class="list-group-item list-group-item-action d-flex justify-content-between gap-2">
                    <span>
                        <span class="fw-semibold">{{ $order->tracking_no }}</span>
                        @if ($showPlate ?? false)· {{ $order->vehicle?->plateForDisplay() }}@endif
                        <span class="text-secondary">· {{ $order->received_at?->timezone('Europe/Istanbul')->format('d.m.Y') }}{{ $order->intake_km !== null ? ' · '.number_format($order->intake_km, 0, ',', '.').' km' : '' }}</span>
                        <span class="d-block text-secondary text-truncate" style="max-width: 32rem">{{ $order->complaint }}</span>
                    </span>
                    <span><span class="badge text-bg-{{ $order->status->badge() }}">{{ $order->status->label() }}</span></span>
                </a>
            @empty
                <div class="list-group-item text-secondary">Servis kaydı yok.</div>
            @endforelse
        </div>
        @if ($orders->count() >= \App\Modules\Service\Support\ServiceHistory::LIMIT)
            <div class="card-footer small text-secondary">Son {{ \App\Modules\Service\Support\ServiceHistory::LIMIT }} kayıt gösteriliyor.</div>
        @endif
    </div>
@endif
