@extends('layouts.panel')

@section('title', 'Müşteriler')

@section('content')
    @php($canManage = \App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, ['musteri.yonet']))
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-end mb-3">
        <form method="GET" action="{{ route('panel.customers.index') }}" class="d-flex flex-wrap gap-2" role="search">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" style="min-width: 260px" placeholder="Ad, ünvan, telefon, müşteri no veya TCKN" aria-label="Müşteri ara">
            <select name="tip" class="form-select" style="width: auto" aria-label="Müşteri tipi">
                <option value="">Tüm tipler</option>
                @foreach (\App\Modules\Customer\Enums\CustomerType::cases() as $type)
                    <option value="{{ $type->value }}" @selected(($filters['tip'] ?? '') === $type->value)>{{ $type->label() }}</option>
                @endforeach
            </select>
            <button class="btn btn-outline-secondary">Ara</button>
        </form>
        @if ($canManage)
            <a href="{{ route('panel.customers.create') }}" class="btn btn-primary">Yeni müşteri</a>
        @endif
    </div>
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>No</th><th>Ad / ünvan</th><th>Telefon</th><th>Tip</th><th class="text-end">Araç</th></tr></thead>
                <tbody>
                @forelse ($customers as $customer)
                    <tr>
                        <td class="text-nowrap small">{{ $customer->customer_no }}</td>
                        <td><a href="{{ route('panel.customers.show', $customer) }}">{{ $customer->display_name }}</a></td>
                        <td class="text-nowrap">{{ $customer->phoneForDisplay() }}</td>
                        <td class="small">{{ $customer->type->label() }}</td>
                        <td class="text-end">{{ $customer->vehicles_count }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-secondary text-center py-4">{{ ($filters['q'] ?? '') !== '' ? 'Aramaya uyan müşteri yok.' : 'Henüz müşteri kaydı yok.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $customers->links() }}</div>
@endsection
