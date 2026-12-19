@extends('layouts.panel')

@section('title', 'Personel')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="small text-secondary">Kullanıcı: {{ $userCount }}{{ $userLimit !== null ? ' / '.$userLimit : '' }}</span>
        <a href="{{ route('panel.staff.create') }}" class="btn btn-primary">Personel davet et</a>
    </div>
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Ad soyad</th><th>Roller</th><th>Şubeler</th><th>Durum</th><th></th></tr></thead>
                <tbody>
                @foreach ($employees as $employee)
                    @php($membership = $employee->user_id ? $memberships->get($employee->user_id) : null)
                    <tr>
                        <td>{{ $employee->fullName() }}<div class="small text-secondary">{{ $employee->email }}</div></td>
                        <td class="small">{{ $employee->roles->pluck('label')->join(', ') ?: '—' }}</td>
                        <td class="small">{{ $employee->branches->pluck('name')->join(', ') ?: '—' }}</td>
                        <td class="small">
                            @if ($employee->status === \App\Modules\Core\Enums\EmployeeStatus::Passive)
                                <span class="badge text-bg-secondary">Pasif</span>
                            @elseif ($membership?->status === \App\Modules\Platform\Enums\MembershipStatus::Invited)
                                <span class="badge text-bg-warning">Davet bekliyor</span>
                            @elseif (! $employee->can_login)
                                <span class="badge text-bg-light">Giriş kapalı</span>
                            @else
                                <span class="badge text-bg-success">Aktif</span>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            @if ($employee->status === \App\Modules\Core\Enums\EmployeeStatus::Active)
                                <a href="{{ route('panel.staff.edit', $employee) }}" class="btn btn-sm btn-outline-secondary">Düzenle</a>
                                @if ($membership?->status === \App\Modules\Platform\Enums\MembershipStatus::Invited)
                                    <form method="POST" action="{{ route('panel.staff.resend', $employee) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-primary">Daveti yenile</button></form>
                                @endif
                                @if (! $employee->is($currentEmployee) && ! $membership?->is_owner)
                                    <form method="POST" action="{{ route('panel.staff.deactivate', $employee) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-danger">Pasifleştir</button></form>
                                @endif
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
