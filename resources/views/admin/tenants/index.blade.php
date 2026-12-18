@extends('layouts.admin')

@section('title', 'İşletmeler')

@section('content')
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
        <form method="GET" action="{{ route('admin.tenants.index') }}" class="d-flex flex-wrap gap-2" role="search">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Kod, ad, alt alan adı, e-posta" aria-label="Ara">
            <select name="status" class="form-select" aria-label="Durum">
                <option value="">Tüm durumlar</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? null) === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-outline-secondary">Ara</button>
        </form>
        <a href="{{ route('admin.tenants.create') }}" class="btn btn-primary">Yeni işletme</a>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th>Kod</th>
                    <th>İşletme</th>
                    <th>Alt alan adı</th>
                    <th>Durum</th>
                    <th>Oluşturulma (UTC)</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($tenants as $tenant)
                    <tr>
                        <td><a href="{{ route('admin.tenants.show', $tenant) }}">{{ $tenant->code }}</a></td>
                        <td>{{ $tenant->display_name }}<div class="small text-secondary">{{ $tenant->legal_name }}</div></td>
                        <td>{{ $tenant->subdomain }}</td>
                        <td>@include('admin.tenants.partials.status', ['status' => $tenant->status])</td>
                        <td class="small">{{ $tenant->created_at?->format('d.m.Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-secondary py-4">Kayıt bulunamadı.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $tenants->links() }}</div>
@endsection
