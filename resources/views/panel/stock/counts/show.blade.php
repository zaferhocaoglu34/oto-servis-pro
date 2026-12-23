@extends('layouts.panel')

@section('title', 'Sayım '.$count->count_no)

@section('content')
    @include('panel.stock._nav')
    @php($D = \App\Modules\Core\Support\Decimal::class)
    @php($open = $count->status === \App\Modules\Inventory\Enums\StockCountStatus::Open && ! $panelRestricted)
    @error('form')<div class="alert alert-danger">{{ $message }}</div>@enderror
    @php($countErrors = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'counted'))->flatten())
    @if ($countErrors->isNotEmpty())<div class="alert alert-danger small">{{ $countErrors->first() }}</div>@endif
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
        <div>
            <h2 class="h5 mb-0">{{ $count->count_no }} <span class="badge text-bg-{{ $count->status->badge() }}">{{ $count->status->label() }}</span></h2>
            <div class="small text-secondary">{{ $count->warehouse?->name }} ({{ $count->warehouse?->branch?->name }}) · başladı {{ $count->started_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}
                @if ($count->completed_at) · tamamlandı {{ $count->completed_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }} ({{ $count->completer?->fullName() }})@endif
            </div>
        </div>
        @if ($open)
            <div class="d-flex gap-2 align-items-start">
                <form method="POST" action="{{ route('panel.stock.counts.complete', $count) }}">@csrf<button class="btn btn-success btn-sm">Sayımı tamamla</button></form>
                <form method="POST" action="{{ route('panel.stock.counts.cancel', $count) }}">@csrf<button class="btn btn-outline-danger btn-sm">İptal et</button></form>
            </div>
        @endif
    </div>
    <form method="POST" action="{{ route('panel.stock.counts.update', $count) }}" class="card" novalidate>
        @csrf @method('PUT')
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Ürün</th><th class="text-end">Başlangıçta</th><th class="text-end">Şu an</th><th style="width: 160px">Sayılan</th><th class="text-end">Fark</th></tr></thead>
                <tbody>
                @foreach ($items as $item)
                    @php($now = (string) ($current[$item->product_id] ?? '0'))
                    <tr>
                        <td>{{ $item->product?->label() }} <span class="small text-secondary">{{ $item->product?->unit?->name }}</span></td>
                        <td class="text-end">{{ $D::forDisplay((string) $item->expected_quantity) }}</td>
                        <td class="text-end">{{ $D::forDisplay($now) }}</td>
                        <td>
                            @if ($open)
                                <input name="counted[{{ $item->product_id }}]" value="{{ old('counted.'.$item->product_id, $item->counted_quantity !== null ? $D::forInput((string) $item->counted_quantity) : '') }}" class="form-control form-control-sm" inputmode="decimal" aria-label="Sayılan miktar">
                            @else
                                {{ $item->counted_quantity !== null ? $D::forDisplay((string) $item->counted_quantity) : '—' }}
                            @endif
                        </td>
                        <td class="text-end">
                            @if ($item->difference !== null)
                                {{ $D::forDisplay((string) $item->difference) }}
                            @elseif ($item->counted_quantity !== null)
                                <span class="text-secondary">{{ $D::forDisplay($D::sub((string) $item->counted_quantity, $now, 3)) }}</span>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if ($open)
            <div class="card-footer d-flex gap-2 align-items-center">
                <button class="btn btn-primary btn-sm">Sayılanları kaydet</button>
                <span class="small text-secondary">Boş bırakılan ürünlerin stoku değişmez. Tamamlayınca fark "sayım farkı" hareketi olarak yazılır.</span>
            </div>
        @endif
    </form>
@endsection
