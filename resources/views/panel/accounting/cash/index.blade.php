@extends('layouts.panel')

@section('title', 'Kasa, banka ve POS')

@section('content')
    @php
        $M = \App\Modules\Core\Support\Money::class;
        $writable = ! $panelRestricted;
        // Alan şablonu ($options) bu değişkeni miras almasın diye ayrı ad kullanılır.
        $transferOptions = $usable->mapWithKeys(fn ($a) => [$a->id => $a->name.' ('.$a->account_type->label().')'])->all();
    @endphp
    @include('panel.accounting._nav', ['tab' => 'cash'])
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Hesap</th><th>Tür</th><th>Şube</th><th>Banka / IBAN</th><th class="text-end">Bakiye</th></tr></thead>
                        <tbody>
                            @forelse ($accounts as $account)
                                <tr class="{{ $account->is_active ? '' : 'text-secondary' }}">
                                    <td><a href="{{ route('panel.accounting.cash.show', $account) }}">{{ $account->name }}</a>@unless ($account->is_active) <span class="badge text-bg-secondary">Pasif</span>@endunless</td>
                                    <td>{{ $account->account_type->label() }}</td>
                                    <td>{{ $account->branch?->name }}</td>
                                    <td class="small">{{ collect([$account->bank_name, $account->iban])->filter()->join(' · ') ?: '—' }}</td>
                                    <td class="text-end text-nowrap fw-semibold {{ str_starts_with((string) $account->balance, '-') ? 'text-danger' : '' }}">{{ $M::format((string) $account->balance) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-secondary text-center py-4">Henüz hesap yok. Tahsilat alabilmek için bir kasa ekleyin.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @if ($writable)
            <div class="col-xl-4">
                @if ($usable->count() > 1)
                    <form method="POST" action="{{ route('panel.accounting.cash.transfer') }}" class="card mb-3" novalidate>
                        @csrf
                        <input type="hidden" name="_form" value="transfer"><input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid7() }}">
                        <div class="card-header">Hesaplar arası transfer</div>
                        <div class="card-body">
                            @include('panel.accounting._field', ['form' => 'transfer', 'name' => 'from_id', 'label' => 'Çıkış hesabı', 'options' => $transferOptions])
                            @include('panel.accounting._field', ['form' => 'transfer', 'name' => 'to_id', 'label' => 'Giriş hesabı', 'options' => $transferOptions, 'empty' => 'Seçin'])
                            @include('panel.accounting._field', ['form' => 'transfer', 'name' => 'amount', 'label' => 'Karşı hesaba geçen tutar (TL)', 'money' => true])
                            @include('panel.accounting._field', ['form' => 'transfer', 'name' => 'commission', 'label' => 'Komisyon (isteğe bağlı)', 'money' => true, 'hint' => 'POS veya banka kesintisi; çıkış hesabından gider yazılır.'])
                            @include('panel.accounting._field', ['form' => 'transfer', 'name' => 'date', 'label' => 'Tarih', 'type' => 'date', 'value' => $today, 'maxDate' => $today])
                            @include('panel.accounting._field', ['form' => 'transfer', 'name' => 'description', 'label' => 'Açıklama (isteğe bağlı)', 'max' => 150])
                        </div>
                        <div class="card-footer text-end"><button class="btn btn-sm btn-primary">Transferi kaydet</button></div>
                    </form>
                @endif
                <form method="POST" action="{{ route('panel.accounting.cash.store') }}" class="card" novalidate>
                    @csrf
                    <input type="hidden" name="_form" value="account">
                    <div class="card-header">Yeni hesap</div>
                    <div class="card-body">
                        @include('panel.accounting._field', ['form' => 'account', 'name' => 'account_type', 'label' => 'Tür', 'options' => collect($types)->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()])
                        @include('panel.accounting._field', ['form' => 'account', 'name' => 'name', 'label' => 'Hesap adı', 'max' => 100])
                        @include('panel.accounting._field', ['form' => 'account', 'name' => 'branch_id', 'label' => 'Şube', 'options' => $branches->pluck('name', 'id')->all(), 'value' => $currentBranch?->id])
                        @include('panel.accounting._field', ['form' => 'account', 'name' => 'bank_name', 'label' => 'Banka (banka ve POS için)', 'max' => 100])
                        @include('panel.accounting._field', ['form' => 'account', 'name' => 'iban', 'label' => 'IBAN (isteğe bağlı)', 'max' => 42])
                    </div>
                    <div class="card-footer text-end"><button class="btn btn-sm btn-primary">Ekle</button></div>
                </form>
            </div>
        @endif
    </div>
@endsection
