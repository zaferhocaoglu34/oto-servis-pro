@extends('layouts.admin')

@section('title', 'Kayıt talepleri')

@section('content')
    <form method="GET" action="{{ route('admin.registrations.index') }}" class="d-flex flex-wrap gap-2 mb-3" role="search">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control w-auto" placeholder="İşletme, e-posta, alt alan adı" aria-label="Ara">
        <select name="status" class="form-select w-auto" aria-label="Durum">
            <option value="">Tüm durumlar</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}" @selected(($filters['status'] ?? null) === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-outline-secondary">Ara</button>
    </form>

    @unless (config('platform.registration.enabled'))
        <div class="alert alert-info small">Self-service kayıt formu şu anda kapalı (REGISTRATION_ENABLED).</div>
    @endunless

    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                <tr>
                    <th>Tarih (UTC)</th>
                    <th>İşletme</th>
                    <th>Yetkili</th>
                    <th>Alt alan adı</th>
                    <th>Durum</th>
                    <th>İşletme kaydı</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($requests as $registration)
                    <tr>
                        <td class="small">{{ $registration->created_at?->format('d.m.Y H:i') }}</td>
                        <td>{{ $registration->business_name }}<div class="small text-secondary">{{ $registration->business_type->label() }}</div></td>
                        <td>{{ $registration->contact_name }}<div class="small text-secondary">{{ $registration->email }}</div></td>
                        <td>{{ $registration->requested_subdomain }}</td>
                        <td>{{ $registration->status->label() }}</td>
                        <td>
                            @if ($registration->tenant)
                                <a href="{{ route('admin.tenants.show', $registration->tenant) }}">{{ $registration->tenant->code }}</a>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">Kayıt talebi yok.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $requests->links() }}</div>
@endsection
