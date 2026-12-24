@extends('layouts.panel')

@section('title', 'Stok sayımları')

@section('content')
    @include('panel.stock._nav')
    @error('warehouse_id')<div class="alert alert-danger">{{ $message }}</div>@enderror
    @unless ($panelRestricted)
        <form method="POST" action="{{ route('panel.stock.counts.store') }}" class="card card-body mb-3 d-flex flex-row flex-wrap gap-2 align-items-end" novalidate>
            @csrf
            <div>
                <label class="form-label small" for="warehouse_id">Depo</label>
                <select id="warehouse_id" name="warehouse_id" class="form-select form-select-sm">
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}">{{ $warehouse->name }} · {{ $warehouse->branch?->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex-grow-1">
                <label class="form-label small" for="note">Not</label>
                <input id="note" name="note" class="form-control form-control-sm" maxlength="2000">
            </div>
            <button class="btn btn-sm btn-primary">Sayım başlat</button>
            <div class="w-100 form-text">Sayım sürerken servis ve alış devam eder; fark, tamamlama anındaki güncel miktara göre hesaplanır.</div>
        </form>
    @endunless
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>No</th><th>Depo</th><th>Başlangıç</th><th>Tamamlanma</th><th class="text-end">Ürün</th><th>Durum</th></tr></thead>
                <tbody>
                @forelse ($counts as $count)
                    <tr>
                        <td><a href="{{ route('panel.stock.counts.show', $count) }}">{{ $count->count_no }}</a></td>
                        <td>{{ $count->warehouse?->name }}</td>
                        <td class="text-nowrap">{{ $count->started_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</td>
                        <td class="text-nowrap">{{ $count->completed_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') ?? '—' }}</td>
                        <td class="text-end">{{ $count->items_count }}</td>
                        <td><span class="badge text-bg-{{ $count->status->badge() }}">{{ $count->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-secondary text-center py-4">Henüz sayım yok.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $counts->links() }}</div>
@endsection
