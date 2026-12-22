@extends('layouts.panel')

@section('title', $vehicle ? $vehicle->plateForDisplay() : 'Yeni araç')

@section('content')
    @php
        $ownerMode = old('owner_mode', 'existing');
        $plateValue = old('plate', $vehicle?->plateForDisplay());
        $foreign = old('foreign_plate', $vehicle && ! \App\Modules\Vehicle\Support\PlateNumber::isTurkish($vehicle->plate));
        $brandId = (int) old('brand_id', $vehicle?->brand_id);
    @endphp
    <form method="POST" action="{{ $vehicle ? route('panel.vehicles.update', $vehicle) : route('panel.vehicles.store') }}" class="card" style="max-width: 860px" novalidate data-vehicle-form>
        @csrf
        @if ($vehicle) @method('PUT') @endif
        <div class="card-body row g-3">
            @unless ($vehicle)
                <fieldset class="col-12">
                    <legend class="form-label fs-6">Aracın sahibi</legend>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="owner_mode" id="owner_mode_existing" value="existing" @checked($ownerMode === 'existing') data-owner-mode>
                        <label class="form-check-label" for="owner_mode_existing">Kayıtlı müşteri</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="owner_mode" id="owner_mode_new" value="new" @checked($ownerMode === 'new') data-owner-mode>
                        <label class="form-check-label" for="owner_mode_new">Yeni müşteri</label>
                    </div>
                    <div class="mt-2 position-relative" data-owner-panel="existing" data-customer-lookup="{{ route('panel.customers.lookup') }}">
                        <input type="hidden" name="customer_id" value="{{ old('customer_id', $owner?->id) }}" data-lookup-value>
                        <input type="search" class="form-control @error('customer_id') is-invalid @enderror" placeholder="Müşteri adı, telefon veya müşteri no yazın"
                               value="{{ old('customer_label', $owner ? $owner->display_name.' · '.$owner->customer_no : '') }}" name="customer_label" autocomplete="off" data-lookup-input aria-label="Müşteri ara">
                        @error('customer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="list-group shadow-sm osp-lookup-results" data-lookup-results></div>
                    </div>
                    <div class="row g-3 mt-0" data-owner-panel="new" data-customer-form>
                        @include('panel.customers._fields', ['p' => 'new_customer', 'customer' => null, 'compact' => true, 'branches' => collect()])
                    </div>
                </fieldset>
                <hr class="my-1">
            @endunless

            <div class="col-md-5">
                <label for="plate" class="form-label">Plaka</label>
                <input id="plate" name="plate" value="{{ $plateValue }}" class="form-control text-uppercase @error('plate') is-invalid @enderror" placeholder="34 ABC 123" maxlength="20" required autocomplete="off">
                @error('plate')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-check mt-1">
                    <input class="form-check-input" type="checkbox" name="foreign_plate" value="1" id="foreign_plate" @checked($foreign)>
                    <label class="form-check-label small" for="foreign_plate">Yabancı veya özel plaka</label>
                </div>
            </div>
            <div class="col-md-4">
                <label for="brand_id" class="form-label">Marka</label>
                <select id="brand_id" name="brand_id" class="form-select @error('brand_id') is-invalid @enderror" data-brand-select data-models='@json($modelsByBrand)'>
                    <option value="">—</option>
                    @foreach ($brands as $brand)
                        <option value="{{ $brand->id }}" @selected($brandId === $brand->id)>{{ $brand->name }}</option>
                    @endforeach
                    @if ($vehicle?->brand && ! $brands->contains('id', $vehicle->brand_id))
                        <option value="{{ $vehicle->brand_id }}" selected>{{ $vehicle->brand->name }} (pasif)</option>
                    @endif
                </select>
                @error('brand_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label for="model_year" class="form-label">Model yılı</label>
                <input id="model_year" name="model_year" type="number" min="1950" max="{{ now()->year + 1 }}" value="{{ old('model_year', $vehicle?->model_year) }}" class="form-control @error('model_year') is-invalid @enderror">
                @error('model_year')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-5">
                <label for="model_name" class="form-label">Model</label>
                <input id="model_name" name="model_name" list="model-options" value="{{ old('model_name', $vehicle?->vehicleModel?->name) }}" class="form-control @error('model_name') is-invalid @enderror" maxlength="100" autocomplete="off">
                <datalist id="model-options" data-model-options></datalist>
                <div class="form-text">Listede yoksa yazın; markanın altına eklenir.</div>
                @error('model_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-4">
                <label for="fuel_type" class="form-label">Yakıt</label>
                <select id="fuel_type" name="fuel_type" class="form-select">
                    <option value="">—</option>
                    @foreach ($fuelTypes as $fuel)
                        <option value="{{ $fuel->value }}" @selected(old('fuel_type', $vehicle?->fuel_type?->value) === $fuel->value)>{{ $fuel->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label for="transmission" class="form-label">Vites</label>
                <select id="transmission" name="transmission" class="form-select">
                    <option value="">—</option>
                    @foreach ($transmissions as $transmission)
                        <option value="{{ $transmission->value }}" @selected(old('transmission', $vehicle?->transmission?->value) === $transmission->value)>{{ $transmission->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-5">
                <label for="vin" class="form-label">Şasi no</label>
                <input id="vin" name="vin" value="{{ old('vin', $vehicle?->vin) }}" class="form-control text-uppercase @error('vin') is-invalid @enderror" maxlength="25" autocomplete="off">
                @error('vin')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-4">
                <label for="engine_no" class="form-label">Motor no</label>
                <input id="engine_no" name="engine_no" value="{{ old('engine_no', $vehicle?->engine_no) }}" class="form-control" maxlength="30">
            </div>
            <div class="col-md-3">
                <label for="color" class="form-label">Renk</label>
                <input id="color" name="color" value="{{ old('color', $vehicle?->color) }}" class="form-control" maxlength="40">
            </div>
            <div class="col-md-5">
                <label for="current_km" class="form-label">Kilometre</label>
                <input id="current_km" name="current_km" type="number" min="0" value="{{ old('current_km', $vehicle?->current_km) }}" class="form-control @error('current_km') is-invalid @enderror">
                @error('current_km')
                    <div class="invalid-feedback">{{ $message }}</div>
                    @if ($vehicle)
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" name="confirm_km_rollback" value="1" id="confirm_km_rollback">
                            <label class="form-check-label small" for="confirm_km_rollback">Düşük kilometre doğru, kaydet</label>
                        </div>
                    @endif
                @enderror
            </div>
            <div class="col-12">
                <label for="notes" class="form-label">Not</label>
                <textarea id="notes" name="notes" rows="2" class="form-control" maxlength="2000">{{ old('notes', $vehicle?->notes) }}</textarea>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ $vehicle ? route('panel.vehicles.show', $vehicle) : ($owner ? route('panel.customers.show', $owner) : route('panel.vehicles.index')) }}" class="btn btn-outline-secondary">Vazgeç</a>
            <button type="submit" class="btn btn-primary">Kaydet</button>
        </div>
    </form>
@endsection
