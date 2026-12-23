@extends('layouts.panel')

@section('title', 'Transfer '.$transfer->transfer_no)

@section('content')
    @include('panel.stock._nav')
    <div class="mb-3">
        <h2 class="h5 mb-0">{{ $transfer->transfer_no }}</h2>
        <div class="small text-secondary">{{ $transfer->fromWarehouse?->name }} ({{ $transfer->fromWarehouse?->branch?->name }}) → {{ $transfer->toWarehouse?->name }} ({{ $transfer->toWarehouse?->branch?->name }}) · {{ $transfer->created_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') }} · {{ $transfer->creator?->fullName() }}</div>
        @if ($transfer->note)<div class="small">{{ $transfer->note }}</div>@endif
    </div>
    <div class="card">
        <table class="table table-sm mb-0">
            <thead><tr><th>Ürün</th><th class="text-end">Miktar</th></tr></thead>
            <tbody>
            @foreach ($transfer->items as $item)
                <tr><td>{{ $item->product?->label() }}</td><td class="text-end">{{ \App\Modules\Core\Support\Decimal::forDisplay((string) $item->quantity) }} {{ $item->product?->unit?->name }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
