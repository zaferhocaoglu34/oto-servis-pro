@extends('layouts.panel')

@section('title', 'Depo transferleri')

@section('content')
    @include('panel.stock._nav')
    <div class="d-flex justify-content-end mb-3">
        @unless ($panelRestricted)<a href="{{ route('panel.stock.transfers.create') }}" class="btn btn-primary">Yeni transfer</a>@endunless
    </div>
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>No</th><th>Tarih</th><th>Kaynak</th><th>Hedef</th><th class="text-end">Satır</th><th>Kişi</th></tr></thead>
                <tbody>
                @forelse ($transfers as $transfer)
                    <tr>
                        <td><a href="{{ route('panel.stock.transfers.show', $transfer) }}">{{ $transfer->transfer_no }}</a></td>
                        <td class="text-nowrap">{{ $transfer->created_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</td>
                        <td>{{ $transfer->fromWarehouse?->name }}</td>
                        <td>{{ $transfer->toWarehouse?->name }}</td>
                        <td class="text-end">{{ $transfer->items_count }}</td>
                        <td>{{ $transfer->creator?->fullName() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-secondary text-center py-4">Henüz transfer yok.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $transfers->links() }}</div>
@endsection
