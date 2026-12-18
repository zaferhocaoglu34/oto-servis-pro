@extends('layouts.admin')

@section('title', $tenant->display_name.' · '.$tenant->code)

@section('content')
    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
        @include('admin.tenants.partials.status', ['status' => $tenant->status])
        <span class="text-secondary small">{{ $tenant->subdomain }}.{{ config('platform.domain') }}</span>
        <div class="ms-auto d-flex gap-2">
            @if ($canResume)
                <form method="POST" action="{{ route('admin.tenants.resume', $tenant) }}">
                    @csrf
                    <button type="submit" class="btn btn-warning btn-sm">Kaldığı yerden devam et</button>
                </form>
            @endif
            @if ($canResendInvitation)
                <form method="POST" action="{{ route('admin.tenants.resend-invitation', $tenant) }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-primary btn-sm">Daveti yeniden gönder</button>
                </form>
            @endif
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header">Kurulum adımları</div>
                <ol class="list-group list-group-flush list-group-numbered">
                    @foreach ($tenant->provisioningSteps as $step)
                        @php
                            $badge = match ($step->status) {
                                \App\Modules\Platform\Enums\StepStatus::Succeeded => 'text-bg-success',
                                \App\Modules\Platform\Enums\StepStatus::Failed => 'text-bg-danger',
                                \App\Modules\Platform\Enums\StepStatus::Running => 'text-bg-warning',
                                default => 'text-bg-light',
                            };
                        @endphp
                        <li class="list-group-item d-flex justify-content-between align-items-start">
                            <div class="ms-2 me-auto">
                                <div>{{ $step->step->label() }}</div>
                                @if ($step->last_error)
                                    <div class="small text-danger text-break">{{ $step->last_error }}</div>
                                @endif
                                <div class="small text-secondary">
                                    Deneme: {{ $step->attempts }}
                                    @if ($step->finished_at) · {{ $step->finished_at->format('d.m.Y H:i:s') }} UTC @endif
                                </div>
                            </div>
                            <span class="badge {{ $badge }}">{{ $step->status->label() }}</span>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-header">İşletme</div>
                <dl class="card-body row mb-0 small">
                    <dt class="col-5">Ticari unvan</dt><dd class="col-7">{{ $tenant->legal_name }}</dd>
                    <dt class="col-5">Tür</dt><dd class="col-7">{{ $tenant->business_type->label() }}</dd>
                    <dt class="col-5">E-posta</dt><dd class="col-7">{{ $tenant->email }}</dd>
                    <dt class="col-5">Telefon</dt><dd class="col-7">{{ $tenant->phone }}</dd>
                    <dt class="col-5">Kaynak</dt>
                    <dd class="col-7">{{ $tenant->registration_request_id ? 'Self-service kayıt' : 'Süper admin'.($tenant->createdByAdmin ? ' ('.$tenant->createdByAdmin->name.')' : '') }}</dd>
                    <dt class="col-5">Veritabanı</dt>
                    <dd class="col-7">{{ $tenant->databaseConnection?->database_name ?? '—' }}
                        @if ($tenant->databaseConnection) <span class="text-secondary">({{ $tenant->databaseConnection->server?->name }}, şema {{ $tenant->databaseConnection->schema_version ?? '—' }})</span>@endif
                    </dd>
                    <dt class="col-5">Aktifleşme</dt><dd class="col-7">{{ $tenant->activated_at?->format('d.m.Y H:i') ?? '—' }}</dd>
                </dl>
            </div>

            <div class="card mb-3">
                <div class="card-header">İşletme sahibi</div>
                <div class="card-body small">
                    @if ($owner)
                        <div>{{ $owner->user?->name }} · {{ $owner->user?->email }}</div>
                        <div class="text-secondary">
                            @if ($owner->status === \App\Modules\Platform\Enums\MembershipStatus::Invited)
                                Davet bekliyor @if ($owner->invitation_expires_at) (bağlantı {{ $owner->invitation_expires_at->format('d.m.Y H:i') }} UTC'ye kadar geçerli) @endif
                            @else
                                {{ $owner->status->label() }}
                            @endif
                        </div>
                    @else
                        <span class="text-secondary">Henüz oluşturulmadı.</span>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-header">Abonelik</div>
                <div class="card-body small">
                    @if ($subscription)
                        <div>{{ $subscription->plan?->name }} · {{ $subscription->status->label() }}</div>
                        @if ($subscription->trial_ends_at)
                            <div class="text-secondary">Deneme bitişi: {{ $subscription->trial_ends_at->format('d.m.Y') }}</div>
                        @endif
                    @else
                        <span class="text-secondary">Henüz başlatılmadı.</span>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
