@extends('layouts.panel')

@section('title', 'Alış faturaları')

@section('content')
    @include('panel.stock._nav')
    @php($M = \App\Modules\Core\Support\Money::class)
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-end mb-3">
        <form method="GET" action="{{ route('panel.stock.purchases.index') }}" class="d-flex gap-2">
            <select name="durum" class="form-select" style="width: auto" aria-label="Durum">
                <option value="">Tüm durumlar</option>
                @foreach (\App\Modules\Inventory\Enums\PurchaseStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected(($filters['durum'] ?? '') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
            <button class="btn btn-outline-secondary">Süz</button>
        </form>
        @unless ($panelRestricted)<a href="{{ route('panel.stock.purchases.create') }}" class="btn btn-primary">Yeni alış faturası</a>@endunless
    </div>
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Tarih</th><th>Fatura no</th><th>Tedarikçi</th><th>Depo</th><th class="text-end">Genel toplam</th><th>Durum</th></tr></thead>
                <tbody>
                @forelse ($invoices as $invoice)
                    <tr>
                        <td class="text-nowrap">{{ $invoice->invoice_date?->format('d.m.Y') }}</td>
                        <td><a href="{{ route('panel.stock.purchases.show', $invoice) }}">{{ $invoice->invoice_no }}</a></td>
                        <td>{{ $invoice->supplier?->company_name }}</td>
                        <td>{{ $invoice->warehouse?->name }}</td>
                        <td class="text-end text-nowrap">{{ $M::format((string) $invoice->grand_total) }}</td>
                        <td><span class="badge text-bg-{{ $invoice->status->badge() }}">{{ $invoice->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-secondary text-center py-4">Henüz alış faturası yok.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $invoices->links() }}</div>
@endsection
