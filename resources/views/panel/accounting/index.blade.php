@extends('layouts.panel')

@section('title', 'Cari hesaplar')

@section('content')
    @php($M = \App\Modules\Core\Support\Money::class)
    @include('panel.accounting._nav', ['tab' => $type->value])
    <form method="GET" action="{{ route('panel.accounting.index') }}" class="d-flex flex-wrap gap-2 mb-3" role="search">
        @if ($type === \App\Modules\Accounting\Enums\CurrentAccountType::Supplier)<input type="hidden" name="tur" value="supplier">@endif
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" style="max-width: 280px" placeholder="Ad, ünvan veya cari kodu" aria-label="Cari ara" maxlength="100">
        <select name="bakiye" class="form-select" style="width: auto" aria-label="Bakiye">
            <option value="">Tüm bakiyeler</option>
            <option value="borclu" @selected(($filters['bakiye'] ?? '') === 'borclu')>Bize borçlu</option>
            <option value="alacakli" @selected(($filters['bakiye'] ?? '') === 'alacakli')>Bizden alacaklı</option>
        </select>
        <button class="btn btn-outline-secondary">Süz</button>
    </form>
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Kod</th><th>Ad / ünvan</th><th class="text-end">Bakiye</th><th></th><th class="text-end">Risk limiti</th></tr></thead>
                <tbody>
                @forelse ($accounts as $account)
                    @php($state = \App\Modules\Core\Support\Decimal::cmp((string) $account->balance, '0'))
                    <tr class="{{ $account->is_active ? '' : 'text-secondary' }}">
                        <td class="small text-nowrap">{{ $account->code }}</td>
                        <td><a href="{{ route('panel.accounting.accounts.show', $account) }}">{{ $account->name }}</a>@unless ($account->is_active) <span class="badge text-bg-secondary">Pasif</span>@endunless</td>
                        <td class="text-end text-nowrap fw-semibold">{{ $M::format(ltrim((string) $account->balance, '-')) }}</td>
                        <td class="small text-nowrap">@if ($state > 0)<span class="text-danger">bize borçlu</span>@elseif ($state < 0)<span class="text-success">bizden alacaklı</span>@endif</td>
                        <td class="text-end text-nowrap">{{ $account->risk_limit === null ? '—' : $M::format((string) $account->risk_limit) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-secondary text-center py-4">Kayıt bulunamadı.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $accounts->links() }}</div>
@endsection
