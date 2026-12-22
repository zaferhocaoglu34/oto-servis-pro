@extends('layouts.panel')

@section('title', 'Araçlar')

@section('content')
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-end mb-3">
        <form method="GET" action="{{ route('panel.vehicles.index') }}" class="d-flex flex-wrap gap-2" role="search">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" style="min-width: 240px" placeholder="Plaka veya şasi no" aria-label="Araç ara">
            <select name="marka" class="form-select" style="width: auto" aria-label="Marka">
                <option value="">Tüm markalar</option>
                @foreach ($brands as $brand)
                    <option value="{{ $brand->id }}" @selected((int) ($filters['marka'] ?? 0) === $brand->id)>{{ $brand->name }}</option>
                @endforeach
            </select>
            <button class="btn btn-outline-secondary">Ara</button>
        </form>
        @if (\App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, ['arac.yonet']))
            <a href="{{ route('panel.vehicles.create') }}" class="btn btn-primary">Yeni araç</a>
        @endif
    </div>
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Plaka</th><th>Marka / model / yıl</th><th>Sahibi</th><th class="text-end">Son km</th></tr></thead>
                <tbody>
                @forelse ($vehicles as $vehicle)
                    <tr>
                        <td class="text-nowrap fw-semibold"><a href="{{ route('panel.vehicles.show', $vehicle) }}">{{ $vehicle->plateForDisplay() }}</a></td>
                        <td class="small">{{ $vehicle->description() ?: '—' }}</td>
                        <td class="small">{{ $vehicle->customer?->display_name }}</td>
                        <td class="text-end text-nowrap">{{ $vehicle->current_km !== null ? number_format($vehicle->current_km, 0, ',', '.') : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-secondary text-center py-4">{{ ($filters['q'] ?? '') !== '' ? 'Aramaya uyan araç yok.' : 'Henüz araç kaydı yok.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $vehicles->links() }}</div>
@endsection
