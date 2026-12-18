@extends('layouts.admin')

@section('title', 'Yeni işletme')

@section('content')
    <form method="POST" action="{{ route('admin.tenants.store') }}" class="card" novalidate>
        @csrf
        <div class="card-body">
            <p class="text-secondary small">İşletme kaydedildiğinde veritabanı otomatik kurulur ve sahibine parola belirleme bağlantısı e-postayla gönderilir. Parolayı siz görmezsiniz.</p>

            <h2 class="h6 mt-3">İşletme</h2>
            <div class="row g-3">
                @include('admin.tenants.partials.field', ['name' => 'legal_name', 'label' => 'Ticari unvan', 'col' => 'col-md-6'])
                @include('admin.tenants.partials.field', ['name' => 'display_name', 'label' => 'Görünen ad', 'col' => 'col-md-6'])
                <div class="col-md-4">
                    <label for="business_type" class="form-label">İşletme türü</label>
                    <select id="business_type" name="business_type" class="form-select @error('business_type') is-invalid @enderror">
                        @foreach ($businessTypes as $type)
                            <option value="{{ $type->value }}" @selected(old('business_type', 'auto_service') === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                    @error('business_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-8">
                    <label for="subdomain" class="form-label">Alt alan adı</label>
                    <div class="input-group has-validation">
                        <input id="subdomain" name="subdomain" value="{{ old('subdomain') }}" class="form-control @error('subdomain') is-invalid @enderror" autocomplete="off" required>
                        <span class="input-group-text">.{{ $domain }}</span>
                        @error('subdomain')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                @include('admin.tenants.partials.field', ['name' => 'email', 'label' => 'İşletme e-postası', 'type' => 'email', 'col' => 'col-md-6'])
                @include('admin.tenants.partials.field', ['name' => 'phone', 'label' => 'Telefon', 'type' => 'tel', 'col' => 'col-md-6'])
                @include('admin.tenants.partials.field', ['name' => 'tax_office', 'label' => 'Vergi dairesi (isteğe bağlı)', 'col' => 'col-md-6', 'required' => false])
                @include('admin.tenants.partials.field', ['name' => 'tax_number', 'label' => 'Vergi numarası (isteğe bağlı)', 'col' => 'col-md-6', 'required' => false])
                @include('admin.tenants.partials.field', ['name' => 'city', 'label' => 'İl', 'col' => 'col-md-4', 'required' => false])
                @include('admin.tenants.partials.field', ['name' => 'district', 'label' => 'İlçe', 'col' => 'col-md-4', 'required' => false])
                @include('admin.tenants.partials.field', ['name' => 'address', 'label' => 'Adres', 'col' => 'col-md-4', 'required' => false])
            </div>

            <h2 class="h6 mt-4">İşletme sahibi</h2>
            <div class="row g-3">
                @include('admin.tenants.partials.field', ['name' => 'owner_name', 'label' => 'Ad soyad', 'col' => 'col-md-6'])
                @include('admin.tenants.partials.field', ['name' => 'owner_email', 'label' => 'E-posta', 'type' => 'email', 'col' => 'col-md-6'])
            </div>

            <h2 class="h6 mt-4">Deneme aboneliği</h2>
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="plan_code" class="form-label">Paket</label>
                    <select id="plan_code" name="plan_code" class="form-select @error('plan_code') is-invalid @enderror">
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->code }}" @selected(old('plan_code', 'baslangic') === $plan->code)>{{ $plan->name }}</option>
                        @endforeach
                    </select>
                    @error('plan_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label for="billing_cycle" class="form-label">Faturalama dönemi</label>
                    <select id="billing_cycle" name="billing_cycle" class="form-select @error('billing_cycle') is-invalid @enderror">
                        @foreach ($billingCycles as $cycle)
                            <option value="{{ $cycle->value }}" @selected(old('billing_cycle', 'monthly') === $cycle->value)>{{ $cycle->label() }}</option>
                        @endforeach
                    </select>
                    @error('billing_cycle')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                @include('admin.tenants.partials.field', ['name' => 'trial_days', 'label' => 'Deneme süresi (gün, boşsa paket varsayılanı)', 'type' => 'number', 'col' => 'col-md-4', 'required' => false])
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ route('admin.tenants.index') }}" class="btn btn-outline-secondary">Vazgeç</a>
            <button type="submit" class="btn btn-primary">İşletmeyi oluştur</button>
        </div>
    </form>
@endsection
