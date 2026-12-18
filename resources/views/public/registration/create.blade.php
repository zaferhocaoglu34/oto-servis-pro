@extends('layouts.public')

@section('title', 'Ücretsiz deneme')
@section('subtitle', '14 gün ücretsiz deneyin. Kredi kartı gerekmez.')

@if ($turnstileSiteKey)
    @push('head')
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endpush
@endif

@section('content')
    <form method="POST" action="{{ route('registration.store') }}" novalidate>
        @csrf
        <div class="row g-3">
            <div class="col-12">
                <label for="business_name" class="form-label">İşletme adı</label>
                <input id="business_name" name="business_name" value="{{ old('business_name') }}" class="form-control @error('business_name') is-invalid @enderror" required>
                @error('business_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="business_type" class="form-label">İşletme türü</label>
                <select id="business_type" name="business_type" class="form-select @error('business_type') is-invalid @enderror">
                    @foreach ($businessTypes as $type)
                        <option value="{{ $type->value }}" @selected(old('business_type', 'auto_service') === $type->value)>{{ $type->label() }}</option>
                    @endforeach
                </select>
                @error('business_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="city" class="form-label">İl</label>
                <input id="city" name="city" value="{{ old('city') }}" class="form-control @error('city') is-invalid @enderror">
                @error('city')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12">
                <label for="subdomain" class="form-label">Panel adresiniz</label>
                <div class="input-group has-validation">
                    <input id="subdomain" name="subdomain" value="{{ old('subdomain') }}" class="form-control @error('subdomain') is-invalid @enderror" autocomplete="off" required>
                    <span class="input-group-text">.{{ $domain }}</span>
                    @error('subdomain')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="col-md-6">
                <label for="contact_name" class="form-label">Adınız soyadınız</label>
                <input id="contact_name" name="contact_name" value="{{ old('contact_name') }}" class="form-control @error('contact_name') is-invalid @enderror" required autocomplete="name">
                @error('contact_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="phone" class="form-label">Telefon</label>
                <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" class="form-control @error('phone') is-invalid @enderror" required autocomplete="tel">
                @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12">
                <label for="email" class="form-label">E-posta</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required autocomplete="email">
                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text">Doğrulama kodu bu adrese gönderilir.</div>
            </div>
            @if ($plans->count() > 1)
                <div class="col-md-6">
                    <label for="plan_code" class="form-label">Paket</label>
                    <select id="plan_code" name="plan_code" class="form-select">
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->code }}" @selected(old('plan_code', 'baslangic') === $plan->code)>{{ $plan->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="billing_cycle" class="form-label">Faturalama</label>
                    <select id="billing_cycle" name="billing_cycle" class="form-select">
                        @foreach ($billingCycles as $cycle)
                            <option value="{{ $cycle->value }}" @selected(old('billing_cycle', 'monthly') === $cycle->value)>{{ $cycle->label() }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-12">
                <div class="form-check">
                    <input class="form-check-input @error('terms') is-invalid @enderror" type="checkbox" value="1" id="terms" name="terms" @checked(old('terms'))>
                    <label class="form-check-label" for="terms">Kullanım koşullarını kabul ediyorum.</label>
                    @error('terms')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="form-check">
                    <input class="form-check-input @error('kvkk') is-invalid @enderror" type="checkbox" value="1" id="kvkk" name="kvkk" @checked(old('kvkk'))>
                    <label class="form-check-label" for="kvkk">KVKK aydınlatma metnini okudum.</label>
                    @error('kvkk')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            @if ($turnstileSiteKey)
                <div class="col-12">
                    <div class="cf-turnstile" data-sitekey="{{ $turnstileSiteKey }}" data-language="tr"></div>
                </div>
            @endif
            @error('captcha')<div class="col-12"><div class="alert alert-danger mb-0">{{ $message }}</div></div>@enderror
        </div>
        <button type="submit" class="btn btn-primary w-100 mt-4">Devam</button>
    </form>
@endsection
