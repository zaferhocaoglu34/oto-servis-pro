@extends('layouts.panel')

@section('title', $account->name)

@section('content')
    @php
        $M = \App\Modules\Core\Support\Money::class;
        $D = \App\Modules\Core\Support\Decimal::class;
        $tz = 'Europe/Istanbul';
        $supplier = $account->account_type === \App\Modules\Accounting\Enums\CurrentAccountType::Supplier;
        $writable = ! $panelRestricted;
        $state = $D::cmp((string) $account->balance, '0');
        $cashOptions = $cashAccounts->mapWithKeys(fn ($a) => [$a->id => $a->name.' ('.$a->account_type->label().($cashAccounts->pluck('branch_id')->unique()->count() > 1 ? ', '.$a->branch?->name : '').')'])->all();
        $serviceOptions = $openServices->mapWithKeys(fn ($s) => [$s->id => $s->tracking_no.' · '.$s->vehicle?->plateForDisplay().' · '.$s->status->label()])->all();
        $opened = old('_form') ?: ($selectedService > 0 ? 'collect' : '');
    @endphp
    @include('panel.accounting._nav', ['tab' => $account->account_type->value])

    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
        <div>
            <div class="small text-secondary">{{ $account->code }} · {{ $supplier ? 'Tedarikçi' : 'Müşteri' }}
                @if ($account->customer && ! $account->customer->trashed() && \App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, ['musteri.goruntule']))
                    · <a href="{{ route('panel.customers.show', $account->customer) }}">Müşteri kartı</a>
                @endif
            </div>
            <div class="fs-4 fw-semibold">{{ $M::format(ltrim((string) $account->balance, '-')) }}
                <span class="fs-6 fw-normal {{ $state > 0 ? 'text-danger' : 'text-success' }}">{{ $state > 0 ? 'bize borçlu' : ($state < 0 ? 'bizden alacaklı' : '') }}</span>
            </div>
            @unless ($supplier)<div class="small text-secondary">Risk limiti: {{ $account->risk_limit === null ? 'sınırsız' : ($D::isZero((string) $account->risk_limit) ? 'veresiye yok' : $M::format((string) $account->risk_limit)) }}</div>@endunless
        </div>
        <button type="button" class="btn btn-sm btn-outline-secondary d-print-none" onclick="window.print()">Ekstreyi yazdır</button>
    </div>

    @if ($writable && ($canCollect || $canManage))
        <div class="card mb-3 d-print-none">
            <div class="card-body d-flex flex-wrap gap-2 align-items-start">
                @if ($cashAccounts->isEmpty() && ($canManage || ! $supplier))
                    <div class="alert alert-warning mb-0 w-100 small">Şubenizde etkin kasa, banka veya POS hesabı yok. @if ($canManage)<a href="{{ route('panel.accounting.cash.index') }}">Hesap tanımlayın.</a>@else Yetkilinizden hesap tanımlamasını isteyin.@endif</div>
                @else
                    @if (! $supplier && $canCollect)
                        <details class="osp-action" @if ($opened === 'collect') open @endif>
                            <summary class="btn btn-sm btn-success">Tahsilat al</summary>
                            <form method="POST" action="{{ route('panel.accounting.payments.collect', $account) }}" class="card card-body mt-2" style="min-width: 320px" novalidate>
                                @csrf
                                <input type="hidden" name="_form" value="collect"><input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid7() }}">
                                @include('panel.accounting._field', ['form' => 'collect', 'name' => 'amount', 'label' => 'Tutar (TL)', 'money' => true, 'value' => $state > 0 ? $D::forInput((string) $account->balance) : ''])
                                @include('panel.accounting._field', ['form' => 'collect', 'name' => 'cash_account_id', 'label' => 'Hesap', 'options' => $cashOptions, 'hint' => 'Nakit kasaya, kart POS hesabına, havale banka hesabına yazılır.'])
                                @if ($serviceOptions !== [])
                                    @include('panel.accounting._field', ['form' => 'collect', 'name' => 'service_order_id', 'label' => 'Servis', 'options' => $serviceOptions, 'empty' => 'Servise bağlama', 'value' => $selectedService ?: '', 'hint' => 'Henüz kapanmamış serviste kapora sayılır.'])
                                @endif
                                @if ($canManage)
                                    @include('panel.accounting._field', ['form' => 'collect', 'name' => 'paid_at', 'label' => 'Tarih', 'type' => 'date', 'value' => $today, 'maxDate' => $today])
                                @endif
                                @include('panel.accounting._field', ['form' => 'collect', 'name' => 'description', 'label' => 'Açıklama (isteğe bağlı)', 'max' => 200])
                                <button class="btn btn-sm btn-success">Tahsilatı kaydet</button>
                            </form>
                        </details>
                    @endif
                    @if ($supplier && $canManage)
                        <details class="osp-action" @if ($opened === 'pay') open @endif>
                            <summary class="btn btn-sm btn-success">Ödeme yap</summary>
                            <form method="POST" action="{{ route('panel.accounting.payments.supplier', $account) }}" class="card card-body mt-2" style="min-width: 320px" novalidate>
                                @csrf
                                <input type="hidden" name="_form" value="pay"><input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid7() }}">
                                @include('panel.accounting._field', ['form' => 'pay', 'name' => 'amount', 'label' => 'Tutar (TL)', 'money' => true])
                                @include('panel.accounting._field', ['form' => 'pay', 'name' => 'cash_account_id', 'label' => 'Hesap', 'options' => $cashOptions])
                                @include('panel.accounting._field', ['form' => 'pay', 'name' => 'method', 'label' => 'Yöntem', 'options' => ['card' => 'Kart (banka hesabından)'], 'empty' => 'Hesap türüne göre'])
                                @include('panel.accounting._field', ['form' => 'pay', 'name' => 'paid_at', 'label' => 'Tarih', 'type' => 'date', 'value' => $today, 'maxDate' => $today])
                                @include('panel.accounting._field', ['form' => 'pay', 'name' => 'description', 'label' => 'Açıklama (isteğe bağlı)', 'max' => 200])
                                <button class="btn btn-sm btn-success">Ödemeyi kaydet</button>
                            </form>
                        </details>
                    @endif
                    @if (! $supplier && $canManage)
                        <details class="osp-action" @if ($opened === 'refund') open @endif>
                            <summary class="btn btn-sm btn-outline-primary">Para iadesi</summary>
                            <form method="POST" action="{{ route('panel.accounting.payments.refund', $account) }}" class="card card-body mt-2" style="min-width: 320px" novalidate>
                                @csrf
                                <input type="hidden" name="_form" value="refund"><input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid7() }}">
                                @include('panel.accounting._field', ['form' => 'refund', 'name' => 'amount', 'label' => 'Tutar (TL)', 'money' => true, 'hint' => 'En çok müşterinin alacağı kadar iade edilir.'])
                                @include('panel.accounting._field', ['form' => 'refund', 'name' => 'cash_account_id', 'label' => 'Hesap', 'options' => $cashOptions])
                                @include('panel.accounting._field', ['form' => 'refund', 'name' => 'paid_at', 'label' => 'Tarih', 'type' => 'date', 'value' => $today, 'maxDate' => $today])
                                @include('panel.accounting._field', ['form' => 'refund', 'name' => 'description', 'label' => 'İade nedeni', 'max' => 200])
                                <button class="btn btn-sm btn-primary">İadeyi kaydet</button>
                            </form>
                        </details>
                    @endif
                @endif
                @if ($canManage)
                    <details class="osp-action" @if ($opened === 'entry') open @endif>
                        <summary class="btn btn-sm btn-outline-primary">Açılış / elle kayıt</summary>
                        <form method="POST" action="{{ route('panel.accounting.entries.store', $account) }}" class="card card-body mt-2" style="min-width: 320px" novalidate>
                            @csrf
                            <input type="hidden" name="_form" value="entry"><input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid7() }}">
                            @include('panel.accounting._field', ['form' => 'entry', 'name' => 'kind', 'label' => 'Tür', 'options' => ['opening' => 'Açılış bakiyesi', 'manual' => 'Borç/alacak düzeltmesi']])
                            @include('panel.accounting._field', ['form' => 'entry', 'name' => 'side', 'label' => 'Yön', 'options' => $supplier ? ['credit' => 'Alacak (biz borçlanırız)', 'debit' => 'Borç (tedarikçi borçlanır)'] : ['debit' => 'Borç (müşteri borçlanır)', 'credit' => 'Alacak (müşteri alacaklanır)']])
                            @include('panel.accounting._field', ['form' => 'entry', 'name' => 'amount', 'label' => 'Tutar (TL)', 'money' => true])
                            @include('panel.accounting._field', ['form' => 'entry', 'name' => 'date', 'label' => 'Tarih', 'type' => 'date', 'value' => $today, 'maxDate' => $today])
                            @include('panel.accounting._field', ['form' => 'entry', 'name' => 'description', 'label' => 'Açıklama', 'max' => 200, 'hint' => 'Kasa hareketi oluşmaz.'])
                            <button class="btn btn-sm btn-primary">Kaydı ekle</button>
                        </form>
                    </details>
                    @unless ($supplier)
                        <details class="osp-action" @if ($opened === 'risk') open @endif>
                            <summary class="btn btn-sm btn-outline-secondary">Risk limiti</summary>
                            <form method="POST" action="{{ route('panel.accounting.risk-limit', $account) }}" class="card card-body mt-2" style="min-width: 280px" novalidate>
                                @csrf @method('PUT')
                                <input type="hidden" name="_form" value="risk">
                                @include('panel.accounting._field', ['form' => 'risk', 'name' => 'risk_limit', 'label' => 'En yüksek borç (TL)', 'money' => true, 'value' => $account->risk_limit === null ? '' : $D::forInput((string) $account->risk_limit), 'hint' => 'Boş: sınırsız. 0: veresiye yok.'])
                                <button class="btn btn-sm btn-primary">Kaydet</button>
                            </form>
                        </details>
                    @endunless
                @endif
            </div>
        </div>
    @endif
    @if (old('_form') === 'reverse')
        @error('reason')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
    @endif

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>Hesap ekstresi</span>
            <form method="GET" action="{{ route('panel.accounting.accounts.show', $account) }}" class="d-flex gap-2">
                <input type="date" name="bas" value="{{ $from }}" class="form-control form-control-sm" aria-label="Başlangıç tarihi">
                <input type="date" name="bit" value="{{ $to }}" class="form-control form-control-sm" aria-label="Bitiş tarihi">
                <button class="btn btn-sm btn-outline-secondary d-print-none">Göster</button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Tarih</th><th>Tür</th><th>Açıklama</th><th class="text-end">Borç</th><th class="text-end">Alacak</th><th class="text-end">Bakiye</th><th class="d-print-none"></th></tr></thead>
                <tbody>
                    <tr class="table-light"><td colspan="5">Devreden bakiye</td><td class="text-end text-nowrap">{{ $M::format($statement['opening']) }}</td><td class="d-print-none"></td></tr>
                    @foreach ($statement['rows'] as $row)
                        @php
                            $t = $row['transaction'];
                            $payment = $t->source_type === \App\Modules\Accounting\Support\PaymentService::SOURCE ? $payments->get($t->source_id) : null;
                            $service = $t->source_type === \App\Modules\Accounting\Support\ServicePostings::SOURCE ? $services->get($t->source_id) : null;
                            $reversed = $t->reversal !== null;
                        @endphp
                        <tr class="{{ $reversed || $t->reversal_of_id ? 'text-secondary' : '' }}">
                            <td class="text-nowrap">{{ $t->transaction_date->timezone($tz)->format('d.m.Y') }}</td>
                            <td class="text-nowrap">{{ $t->transaction_type->label() }}@if ($t->reversal_of_id) <span class="badge text-bg-secondary">Ters kayıt</span>@elseif ($reversed) <span class="badge text-bg-secondary">Geri alındı</span>@endif</td>
                            <td>@if ($service)<a href="{{ route('panel.services.show', $service) }}">{{ $t->description }}</a>@else{{ $t->description }}@endif</td>
                            <td class="text-end text-nowrap">{{ $D::isZero((string) $t->debit) ? '' : $M::format((string) $t->debit) }}</td>
                            <td class="text-end text-nowrap">{{ $D::isZero((string) $t->credit) ? '' : $M::format((string) $t->credit) }}</td>
                            <td class="text-end text-nowrap">{{ $M::format($row['balance']) }}</td>
                            <td class="text-end text-nowrap d-print-none">
                                @if ($payment && ! $t->reversal_of_id && $canCollect)
                                    <a href="{{ route('panel.accounting.payments.receipt', $payment) }}" class="small" target="_blank" rel="noopener">Makbuz</a>
                                @endif
                                @if ($writable && $canManage && ! $reversed && ! $t->reversal_of_id && ($payment || $t->transaction_type->isManual()))
                                    <details class="d-inline-block osp-action">
                                        <summary class="btn btn-sm btn-link text-danger p-0 ms-2">{{ $payment ? 'İptal' : 'Geri al' }}</summary>
                                        <form method="POST" action="{{ $payment ? route('panel.accounting.payments.cancel', $payment) : route('panel.accounting.entries.reverse', [$account, $t]) }}" class="card card-body mt-1 text-start" style="min-width: 260px">
                                            @csrf
                                            <input type="hidden" name="_form" value="reverse">
                                            <input name="reason" class="form-control form-control-sm mb-1" maxlength="200" placeholder="Gerekçe" aria-label="Gerekçe" required>
                                            <button class="btn btn-sm btn-danger">{{ $payment ? 'Kaydı iptal et' : 'Ters kayıt yaz' }}</button>
                                        </form>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    <tr class="table-light fw-semibold"><td colspan="3">Dönem toplamı</td><td class="text-end text-nowrap">{{ $M::format($statement['debit']) }}</td><td class="text-end text-nowrap">{{ $M::format($statement['credit']) }}</td><td class="text-end text-nowrap">{{ $M::format($statement['closing']) }}</td><td class="d-print-none"></td></tr>
                </tbody>
            </table>
        </div>
        <div class="card-footer small text-secondary">Artı bakiye hesap sahibinin işletmeye borcudur, eksi bakiye işletmenin borcudur.</div>
    </div>
@endsection
