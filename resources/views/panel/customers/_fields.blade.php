{{-- Müşteri alanları. $p: alan adı öneki (araç formundaki hızlı müşteri için "new_customer"), $customer: düzenlenen kayıt veya null. --}}
@php
    $name = fn (string $f) => $p === '' ? $f : "{$p}[{$f}]";
    $key = fn (string $f) => $p === '' ? $f : "{$p}.{$f}";
    $id = fn (string $f) => ($p === '' ? '' : $p.'-').$f;
    $type = old($key('type'), $customer?->type->value ?? \App\Modules\Customer\Enums\CustomerType::Individual->value);
@endphp
<div class="col-12" data-customer-type>
    @foreach (\App\Modules\Customer\Enums\CustomerType::cases() as $option)
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="{{ $name('type') }}" id="{{ $id('type-'.$option->value) }}" value="{{ $option->value }}" @checked($type === $option->value)>
            <label class="form-check-label" for="{{ $id('type-'.$option->value) }}">{{ $option->label() }}</label>
        </div>
    @endforeach
</div>
<div class="col-md-6" data-show-for="individual">
    <label for="{{ $id('first_name') }}" class="form-label">Ad</label>
    <input id="{{ $id('first_name') }}" name="{{ $name('first_name') }}" value="{{ old($key('first_name'), $customer?->first_name) }}" class="form-control @error($key('first_name')) is-invalid @enderror" maxlength="100">
    @error($key('first_name'))<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
<div class="col-md-6" data-show-for="individual">
    <label for="{{ $id('last_name') }}" class="form-label">Soyad</label>
    <input id="{{ $id('last_name') }}" name="{{ $name('last_name') }}" value="{{ old($key('last_name'), $customer?->last_name) }}" class="form-control @error($key('last_name')) is-invalid @enderror" maxlength="100">
    @error($key('last_name'))<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
<div class="col-12" data-show-for="corporate">
    <label for="{{ $id('company_name') }}" class="form-label">Ünvan</label>
    <input id="{{ $id('company_name') }}" name="{{ $name('company_name') }}" value="{{ old($key('company_name'), $customer?->company_name) }}" class="form-control @error($key('company_name')) is-invalid @enderror" maxlength="255">
    @error($key('company_name'))<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
<div class="col-md-6">
    <label for="{{ $id('phone') }}" class="form-label">Telefon</label>
    <input id="{{ $id('phone') }}" name="{{ $name('phone') }}" type="tel" value="{{ old($key('phone'), $customer?->phoneForDisplay()) }}" class="form-control @error($key('phone')) is-invalid @enderror" placeholder="0532 123 45 67" maxlength="25">
    @error($key('phone'))<div class="invalid-feedback">{{ $message }}</div>@enderror
    @if (session('duplicate_phone'))
        <div class="form-check mt-1">
            <input class="form-check-input" type="checkbox" name="confirm_duplicate_phone" value="1" id="{{ $id('confirm_duplicate_phone') }}">
            <label class="form-check-label small" for="{{ $id('confirm_duplicate_phone') }}">Aynı numarayla yine de kaydet</label>
        </div>
    @endif
</div>
@if (! $compact)
    <div class="col-md-6">
        <label for="{{ $id('phone_secondary') }}" class="form-label">İkinci telefon</label>
        <input id="{{ $id('phone_secondary') }}" name="{{ $name('phone_secondary') }}" type="tel" value="{{ old($key('phone_secondary'), \App\Modules\Customer\Support\PhoneNumber::format($customer?->phone_secondary)) }}" class="form-control @error($key('phone_secondary')) is-invalid @enderror" maxlength="25">
        @error($key('phone_secondary'))<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6" data-show-for="individual">
        <label for="{{ $id('national_id') }}" class="form-label">TC kimlik no <span class="text-secondary small">(isteğe bağlı)</span></label>
        <input id="{{ $id('national_id') }}" name="{{ $name('national_id') }}" inputmode="numeric" value="{{ old($key('national_id'), $customer?->national_id) }}" class="form-control @error($key('national_id')) is-invalid @enderror" maxlength="11" autocomplete="off">
        @error($key('national_id'))<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-3" data-show-for="corporate">
        <label for="{{ $id('tax_number') }}" class="form-label">Vergi no <span class="text-secondary small">(isteğe bağlı)</span></label>
        <input id="{{ $id('tax_number') }}" name="{{ $name('tax_number') }}" inputmode="numeric" value="{{ old($key('tax_number'), $customer?->tax_number) }}" class="form-control @error($key('tax_number')) is-invalid @enderror" maxlength="10">
        @error($key('tax_number'))<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-3" data-show-for="corporate">
        <label for="{{ $id('tax_office') }}" class="form-label">Vergi dairesi</label>
        <input id="{{ $id('tax_office') }}" name="{{ $name('tax_office') }}" value="{{ old($key('tax_office'), $customer?->tax_office) }}" class="form-control @error($key('tax_office')) is-invalid @enderror" maxlength="100">
        @error($key('tax_office'))<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label for="{{ $id('email') }}" class="form-label">E-posta</label>
        <input id="{{ $id('email') }}" name="{{ $name('email') }}" type="email" value="{{ old($key('email'), $customer?->email) }}" class="form-control @error($key('email')) is-invalid @enderror" maxlength="191">
        @error($key('email'))<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-3">
        <label for="{{ $id('city') }}" class="form-label">İl</label>
        <input id="{{ $id('city') }}" name="{{ $name('city') }}" value="{{ old($key('city'), $customer?->city) }}" class="form-control @error($key('city')) is-invalid @enderror" maxlength="60">
    </div>
    <div class="col-md-3">
        <label for="{{ $id('district') }}" class="form-label">İlçe</label>
        <input id="{{ $id('district') }}" name="{{ $name('district') }}" value="{{ old($key('district'), $customer?->district) }}" class="form-control @error($key('district')) is-invalid @enderror" maxlength="60">
    </div>
    <div class="col-12">
        <label for="{{ $id('address') }}" class="form-label">Adres</label>
        <textarea id="{{ $id('address') }}" name="{{ $name('address') }}" rows="2" class="form-control @error($key('address')) is-invalid @enderror" maxlength="1000">{{ old($key('address'), $customer?->address) }}</textarea>
    </div>
    @if ($branches->count() > 1)
        <div class="col-md-6">
            <label for="{{ $id('preferred_branch_id') }}" class="form-label">Tercih ettiği şube</label>
            <select id="{{ $id('preferred_branch_id') }}" name="{{ $name('preferred_branch_id') }}" class="form-select">
                <option value="">—</option>
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}" @selected((int) old($key('preferred_branch_id'), $customer?->preferred_branch_id) === $branch->id)>{{ $branch->name }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="col-12">
        <label for="{{ $id('notes') }}" class="form-label">Not</label>
        <textarea id="{{ $id('notes') }}" name="{{ $name('notes') }}" rows="2" class="form-control" maxlength="2000">{{ old($key('notes'), $customer?->notes) }}</textarea>
    </div>
@endif
<div class="col-12">
    <div class="form-check">
        <input class="form-check-input" type="checkbox" name="{{ $name('kvkk_consent') }}" value="1" id="{{ $id('kvkk_consent') }}" @checked(old($key('kvkk_consent'), $customer?->kvkk_consent_at !== null))>
        <label class="form-check-label" for="{{ $id('kvkk_consent') }}">KVKK aydınlatma metni müşteriye iletildi</label>
    </div>
    <div class="form-check">
        <input class="form-check-input" type="checkbox" name="{{ $name('notification_consent') }}" value="1" id="{{ $id('notification_consent') }}" @checked(old($key('notification_consent'), $customer?->notification_consent))>
        <label class="form-check-label" for="{{ $id('notification_consent') }}">Servis durumu bilgilendirme mesajı almayı kabul ediyor</label>
    </div>
    <div class="form-check">
        <input class="form-check-input" type="checkbox" name="{{ $name('marketing_consent') }}" value="1" id="{{ $id('marketing_consent') }}" @checked(old($key('marketing_consent'), $customer?->marketing_consent))>
        <label class="form-check-label" for="{{ $id('marketing_consent') }}">Kampanya ve hatırlatma (pazarlama) mesajı almayı kabul ediyor</label>
    </div>
</div>
