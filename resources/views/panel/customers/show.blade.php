@extends('layouts.panel')

@section('title', $customer->display_name)

@section('content')
    @php
        $can = fn (string $perm) => \App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, [$perm]);
        $anonymized = $customer->isAnonymized();
        $eventLabels = [
            'customer.created' => 'Kayıt açıldı', 'customer.updated' => 'Bilgiler güncellendi',
            'customer.anonymized' => 'KVKK anonimleştirme', 'customer.deleted' => 'Silindi',
        ];
    @endphp
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-3">
        <div>
            <div class="small text-secondary">{{ $customer->customer_no }} · {{ $customer->type->label() }}</div>
            @if ($anonymized)<span class="badge text-bg-secondary">Anonimleştirildi</span>@endif
        </div>
        <div class="d-flex gap-2">
            @if (! $anonymized && $can('musteri.yonet'))
                <a href="{{ route('panel.customers.edit', $customer) }}" class="btn btn-outline-secondary">Düzenle</a>
            @endif
            @if ($can('arac.yonet'))
                <a href="{{ route('panel.vehicles.create', ['musteri' => $customer->uuid]) }}" class="btn btn-primary">Araç ekle</a>
            @endif
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card mb-3">
                <div class="card-header">Bilgiler</div>
                <div class="card-body">
                    <dl class="row mb-0 small">
                        <dt class="col-sm-4">Telefon</dt><dd class="col-sm-8">{{ $customer->phoneForDisplay() ?: '—' }}{{ $customer->phone_secondary ? ' · '.\App\Modules\Customer\Support\PhoneNumber::format($customer->phone_secondary) : '' }}</dd>
                        <dt class="col-sm-4">E-posta</dt><dd class="col-sm-8">{{ $customer->email ?: '—' }}</dd>
                        @if ($customer->type === \App\Modules\Customer\Enums\CustomerType::Individual)
                            <dt class="col-sm-4">TC kimlik no</dt><dd class="col-sm-8">{{ $customer->maskedNationalId() ?: '—' }}</dd>
                        @else
                            <dt class="col-sm-4">Vergi no / dairesi</dt><dd class="col-sm-8">{{ $customer->tax_number ?: '—' }}{{ $customer->tax_office ? ' · '.$customer->tax_office : '' }}</dd>
                        @endif
                        <dt class="col-sm-4">Adres</dt><dd class="col-sm-8">{{ collect([$customer->address, $customer->district, $customer->city])->filter()->join(', ') ?: '—' }}</dd>
                        @if ($customer->preferredBranch)
                            <dt class="col-sm-4">Tercih ettiği şube</dt><dd class="col-sm-8">{{ $customer->preferredBranch->name }}</dd>
                        @endif
                        <dt class="col-sm-4">İzinler</dt>
                        <dd class="col-sm-8">
                            KVKK aydınlatma: {{ $customer->kvkk_consent_at ? $customer->kvkk_consent_at->timezone('Europe/Istanbul')->format('d.m.Y') : 'yok' }} ·
                            Bilgilendirme: {{ $customer->notification_consent ? 'var' : 'yok' }} ·
                            Pazarlama: {{ $customer->marketing_consent ? 'var' : 'yok' }}
                        </dd>
                        @if ($customer->notes)
                            <dt class="col-sm-4">Not</dt><dd class="col-sm-8" style="white-space: pre-line">{{ $customer->notes }}</dd>
                        @endif
                    </dl>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header">Araçları</div>
                <div class="list-group list-group-flush">
                    @forelse ($customer->vehicles as $vehicle)
                        <a href="{{ route('panel.vehicles.show', $vehicle) }}" class="list-group-item list-group-item-action d-flex justify-content-between">
                            <span class="fw-semibold">{{ $vehicle->plateForDisplay() }}</span>
                            <span class="small text-secondary">{{ $vehicle->description() ?: '—' }}{{ $vehicle->current_km !== null ? ' · '.number_format($vehicle->current_km, 0, ',', '.').' km' : '' }}</span>
                        </a>
                    @empty
                        <div class="list-group-item text-secondary small">Kayıtlı aracı yok.</div>
                    @endforelse
                </div>
            </div>

            @include('panel.services._history', [
                'orders' => \App\Modules\Service\Support\ServiceHistory::forCustomer($currentEmployee, $customer->id),
                'showPlate' => true,
            ])

            @if ($account && $can('cari.goruntule'))
                <div class="card mt-3">
                    <div class="card-header d-flex justify-content-between"><span>Son cari hareketleri</span><a href="{{ route('panel.accounting.accounts.show', $account) }}">Ekstre</a></div>
                    <ul class="list-group list-group-flush small">
                        @forelse ($account->transactions()->orderByDesc('id')->limit(5)->get() as $transaction)
                            <li class="list-group-item d-flex justify-content-between gap-2">
                                <span>{{ $transaction->transaction_date->timezone('Europe/Istanbul')->format('d.m.Y') }} · {{ $transaction->description }}</span>
                                <span class="text-nowrap">{{ \App\Modules\Core\Support\Money::format(\App\Modules\Core\Support\Decimal::sub((string) $transaction->debit, (string) $transaction->credit, 2)) }}</span>
                            </li>
                        @empty
                            <li class="list-group-item text-secondary">Hareket yok.</li>
                        @endforelse
                    </ul>
                </div>
            @endif
        </div>

        <div class="col-lg-5">
            @if ($account)
                <div class="card mb-3">
                    <div class="card-header">Cari hesap</div>
                    <div class="card-body d-flex justify-content-between">
                        <span class="small">@if ($can('cari.goruntule'))<a href="{{ route('panel.accounting.accounts.show', $account) }}">{{ $account->code }}</a>@else{{ $account->code }}@endif<span class="d-block text-secondary">Risk limiti: {{ $account->risk_limit === null ? 'sınırsız' : \App\Modules\Core\Support\Money::format((string) $account->risk_limit) }}</span></span>
                        <span class="fw-semibold">{{ \App\Modules\Core\Support\Money::format($account->balance) }}</span>
                    </div>
                </div>
            @endif

            <div class="card mb-3">
                <div class="card-header">İşlem geçmişi</div>
                <ul class="list-group list-group-flush small">
                    @forelse ($history as $entry)
                        @php($by = $entry->employee_id ? $employees->get($entry->employee_id) : null)
                        <li class="list-group-item">
                            {{ $eventLabels[$entry->event] ?? $entry->event }}
                            <span class="text-secondary">· {{ $entry->created_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}{{ $by ? ' · '.trim($by->first_name.' '.$by->last_name) : '' }}</span>
                        </li>
                    @empty
                        <li class="list-group-item text-secondary">Kayıt yok.</li>
                    @endforelse
                </ul>
            </div>

            @if ($can('musteri.sil') && ! $anonymized)
                <div class="card border-danger-subtle">
                    <div class="card-header">Silme ve KVKK</div>
                    <div class="card-body small">
                        @if ($customer->vehicles->isEmpty())
                            <form method="POST" action="{{ route('panel.customers.destroy', $customer) }}" class="mb-3">
                                @csrf @method('DELETE')
                                <p class="mb-2">Aracı olmayan müşteri kartı silinebilir.</p>
                                <button class="btn btn-sm btn-outline-danger">Müşteriyi sil</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('panel.customers.anonymize', $customer) }}">
                            @csrf
                            <p class="mb-2"><strong>KVKK anonimleştirme</strong> ad, telefon, e-posta, adres, TC kimlik no ve notları kalıcı olarak siler. Müşteri no, cari hesap, araçlar ve servis geçmişi mali kayıt olarak kalır. <strong>Geri alınamaz.</strong></p>
                            <label for="confirm_no" class="form-label">Onay için müşteri numarasını yazın ({{ $customer->customer_no }})</label>
                            <input id="confirm_no" name="confirm_no" class="form-control form-control-sm mb-2 @error('confirm_no') is-invalid @enderror" autocomplete="off">
                            @error('confirm_no')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <button class="btn btn-sm btn-danger">Kişisel verileri sil</button>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
