@extends('layouts.panel')

@section('title', $account->name)

@section('content')
    @php
        $M = \App\Modules\Core\Support\Money::class;
        $tz = 'Europe/Istanbul';
        $writable = ! $panelRestricted;
    @endphp
    @include('panel.accounting._nav', ['tab' => 'cash'])
    <div class="mb-3">
        <div class="small text-secondary">{{ $account->account_type->label() }} · {{ $account->branch?->name }}{{ $account->iban ? ' · '.$account->iban : '' }}</div>
        <div class="fs-4 fw-semibold">{{ $M::format((string) $account->balance) }}</div>
    </div>
    @if (old('_form') === 'reverse')
        @error('reason')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
    @endif
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header">Hareketler</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Tarih</th><th>Tür</th><th>Açıklama</th><th class="text-end">Giriş</th><th class="text-end">Çıkış</th><th class="text-end">Bakiye</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($movements as $movement)
                                @php($out = str_starts_with((string) $movement->amount, '-'))
                                <tr class="{{ $movement->reversal || $movement->reversal_of_id ? 'text-secondary' : '' }}">
                                    <td class="text-nowrap">{{ $movement->movement_date->timezone($tz)->format('d.m.Y') }}</td>
                                    <td class="text-nowrap">{{ $movement->movement_type->label() }}@if ($movement->reversal_of_id) <span class="badge text-bg-secondary">Ters kayıt</span>@elseif ($movement->reversal) <span class="badge text-bg-secondary">Geri alındı</span>@endif</td>
                                    @php($party = $movement->source_type === \App\Modules\Accounting\Support\PaymentService::SOURCE ? $payments->get($movement->source_id)?->account?->name : null)
                                    <td>{{ $movement->description }}{{ $party ? ' · '.$party : '' }}<div class="small text-secondary">{{ $movement->creator?->fullName() }}</div></td>
                                    <td class="text-end text-nowrap">{{ $out ? '' : $M::format((string) $movement->amount) }}</td>
                                    <td class="text-end text-nowrap">{{ $out ? $M::format(ltrim((string) $movement->amount, '-')) : '' }}</td>
                                    <td class="text-end text-nowrap">{{ $M::format((string) $movement->balance_after) }}</td>
                                    <td class="text-end text-nowrap">
                                        @if ($writable && ! $movement->reversal && ! $movement->reversal_of_id && $movement->movement_type->isReversibleHere())
                                            <details class="d-inline-block osp-action">
                                                <summary class="btn btn-sm btn-link text-danger p-0">Geri al</summary>
                                                <form method="POST" action="{{ route('panel.accounting.cash.movements.reverse', [$account, $movement]) }}" class="card card-body mt-1 text-start" style="min-width: 260px">
                                                    @csrf
                                                    <input type="hidden" name="_form" value="reverse">
                                                    <input name="reason" class="form-control form-control-sm mb-1" maxlength="200" placeholder="Gerekçe" aria-label="Gerekçe" required>
                                                    <button class="btn btn-sm btn-danger">Ters kayıt yaz</button>
                                                </form>
                                            </details>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-secondary text-center py-4">Henüz hareket yok.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="mt-3">{{ $movements->links() }}</div>
        </div>
        @if ($writable)
            <div class="col-xl-4">
                @if ($account->is_active)
                    <form method="POST" action="{{ route('panel.accounting.cash.movements.store', $account) }}" class="card mb-3" novalidate>
                        @csrf
                        <input type="hidden" name="_form" value="movement"><input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid7() }}">
                        <div class="card-header">Gider veya diğer hareket</div>
                        <div class="card-body">
                            @include('panel.accounting._field', ['form' => 'movement', 'name' => 'type', 'label' => 'Tür', 'options' => collect($manualTypes)->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()])
                            @include('panel.accounting._field', ['form' => 'movement', 'name' => 'amount', 'label' => 'Tutar (TL)', 'money' => true])
                            @include('panel.accounting._field', ['form' => 'movement', 'name' => 'date', 'label' => 'Tarih', 'type' => 'date', 'value' => $today, 'maxDate' => $today])
                            @include('panel.accounting._field', ['form' => 'movement', 'name' => 'description', 'label' => 'Açıklama', 'max' => 200])
                        </div>
                        <div class="card-footer text-end"><button class="btn btn-sm btn-primary">Kaydet</button></div>
                    </form>
                @endif
                <form method="POST" action="{{ route('panel.accounting.cash.update', $account) }}" class="card" novalidate>
                    @csrf @method('PUT')
                    <input type="hidden" name="_form" value="account">
                    <div class="card-header">Hesap bilgileri</div>
                    <div class="card-body">
                        @include('panel.accounting._field', ['form' => 'account', 'name' => 'name', 'label' => 'Hesap adı', 'max' => 100, 'value' => $account->name])
                        @include('panel.accounting._field', ['form' => 'account', 'name' => 'bank_name', 'label' => 'Banka', 'max' => 100, 'value' => $account->bank_name])
                        @include('panel.accounting._field', ['form' => 'account', 'name' => 'iban', 'label' => 'IBAN', 'max' => 42, 'value' => $account->iban])
                        <input type="hidden" name="is_active" value="0">
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="account_active" @checked($account->is_active)><label class="form-check-label" for="account_active">Etkin (yeni işlemde seçilebilir)</label></div>
                    </div>
                    <div class="card-footer text-end"><button class="btn btn-sm btn-primary">Kaydet</button></div>
                </form>
            </div>
        @endif
    </div>
@endsection
