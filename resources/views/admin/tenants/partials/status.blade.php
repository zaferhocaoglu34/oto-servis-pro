@php
    $class = match ($status) {
        \App\Modules\Platform\Enums\TenantStatus::Active => 'text-bg-success',
        \App\Modules\Platform\Enums\TenantStatus::ProvisionFailed => 'text-bg-danger',
        \App\Modules\Platform\Enums\TenantStatus::Pending, \App\Modules\Platform\Enums\TenantStatus::Provisioning => 'text-bg-warning',
        default => 'text-bg-secondary',
    };
@endphp
<span class="badge {{ $class }}">{{ $status->label() }}</span>
