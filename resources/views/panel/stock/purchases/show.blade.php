@extends('layouts.panel')

@section('title', 'Alış faturası '.$invoice->invoice_no)

@section('content')
    @include('panel.stock._nav')
    @php($M = \App\Modules\Core\Support\Money::class)
    @php($D = \App\Modules\Core\Support\Decimal::class)
    @php($draft = $invoice->status === \App\Modules\Inventory\Enums\PurchaseStatus::Draft)
    @php($writable = ! $panelRestricted)
    @error('form')<div class="alert alert-danger">{{ $message }}</div>@enderror
    @error('reason')<div class="alert alert-danger">{{ $message }}</div>@enderror
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
        <div>
            <h2 class="h5 mb-0">{{ $invoice->invoice_no }} <span class="badge text-bg-{{ $invoice->status->badge() }}">{{ $invoice->status->label() }}</span></h2>
            <div class="small text-secondary">{{ $invoice->supplier?->company_name }} · {{ $invoice->invoice_date?->format('d.m.Y') }} · {{ $invoice->warehouse?->name }} ({{ $invoice->warehouse?->branch?->name }})</div>
            @if ($invoice->posted_at)<div class="small text-secondary">Kesinleşti: {{ $invoice->posted_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }} · {{ $invoice->poster?->fullName() }}</div>@endif
        </div>
        @if ($writable && $invoice->status !== \App\Modules\Inventory\Enums\PurchaseStatus::Cancelled)
            <div class="d-flex flex-wrap gap-2 align-items-start">
                @if ($draft)
                    <a href="{{ route('panel.stock.purchases.edit', $invoice) }}" class="btn btn-outline-primary btn-sm">Düzenle</a>
                    <form method="POST" action="{{ route('panel.stock.purchases.post', $invoice) }}">@csrf<button class="btn btn-success btn-sm">Kesinleştir (stoka al)</button></form>
                @endif
                <details class="osp-action">
                    <summary class="btn btn-outline-danger btn-sm">İptal et</summary>
                    <form method="POST" action="{{ route('panel.stock.purchases.cancel', $invoice) }}" class="card card-body mt-1" style="min-width: 280px">
                        @csrf
                        <input name="reason" class="form-control form-control-sm mb-1" maxlength="255" placeholder="İptal gerekçesi" aria-label="İptal gerekçesi" required>
                        <button class="btn btn-sm btn-danger">İptali onayla</button>
                        @unless ($draft)<div class="form-text">Ürünler alış maliyetiyle stoktan çıkarılır (ters kayıt).</div>@endunless
                    </form>
                </details>
            </div>
        @endif
    </div>
    <div class="card mb-3">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Ürün</th><th class="text-end">Miktar</th><th class="text-end">Birim fiyat</th><th class="text-end">İndirim</th><th class="text-end">Ara toplam</th><th class="text-end">KDV</th><th class="text-end">Toplam</th></tr></thead>
                <tbody>
                @foreach ($invoice->items as $item)
                    <tr>
                        <td>{{ $item->product?->sku }} · {{ $item->description }}</td>
                        <td class="text-end">{{ $D::forDisplay((string) $item->quantity) }} {{ $item->product?->unit?->name }}</td>
                        <td class="text-end">{{ $M::format($D::round((string) $item->unit_price, 2)) }}</td>
                        <td class="text-end">{{ $M::format((string) $item->discount_amount) }}</td>
                        <td class="text-end">{{ $M::format((string) $item->line_subtotal) }}</td>
                        <td class="text-end">%{{ $D::forDisplay((string) $item->vat_rate) }} · {{ $M::format((string) $item->line_vat) }}</td>
                        <td class="text-end">{{ $M::format((string) $item->line_total) }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot class="small">
                    <tr><td colspan="6" class="text-end">Brüt toplam</td><td class="text-end">{{ $M::format((string) $invoice->subtotal) }}</td></tr>
                    <tr><td colspan="6" class="text-end">İndirim</td><td class="text-end">{{ $M::format((string) $invoice->discount_total) }}</td></tr>
                    <tr><td colspan="6" class="text-end">KDV</td><td class="text-end">{{ $M::format((string) $invoice->vat_total) }}</td></tr>
                    <tr class="fw-semibold"><td colspan="6" class="text-end">Genel toplam</td><td class="text-end">{{ $M::format((string) $invoice->grand_total) }}</td></tr>
                </tfoot>
            </table>
        </div>
    </div>
    @if ($invoice->note)<div class="card card-body small" style="white-space: pre-line">{{ $invoice->note }}</div>@endif
    <p class="small text-secondary mt-3">Fatura kesinleşince genel toplam tedarikçinin carisine borcumuz olarak yazılır, iptal edilirse ters kayıtla geri alınır.</p>
@endsection
