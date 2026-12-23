@extends('layouts.panel')

@section('title', 'Yeni servis kabulü')

@section('content')
    @php
        $mode = old('vehicle_mode', 'existing');
        $prefill = $prefillVehicle;
        $oldMarks = collect(old('hasar', []))->map(fn ($v) => (string) $v)->all();
        $marksByZone = [];
        foreach ($oldMarks as $value) {
            [$z, $t] = array_pad(explode(':', $value, 2), 2, '');
            $marksByZone[$z][] = $t;
        }
        $fuel = (int) old('fuel_level', 4);
    @endphp
    <form method="POST" action="{{ route('panel.services.store') }}" enctype="multipart/form-data" novalidate data-intake-form
          data-lookup-url="{{ route('panel.services.lookup-vehicle') }}" style="max-width: 1100px">
        @csrf
        @if ($appointment)
            <input type="hidden" name="appointment_id" value="{{ $appointment->id }}">
            <div class="alert alert-info small">Randevudan servis açılıyor: {{ $appointment->starts_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }} · {{ $appointment->contactLabel() }}</div>
        @endif

        <div class="row g-3">
            <div class="col-xl-7">
                <div class="card mb-3">
                    <div class="card-header">1. Araç ve müşteri</div>
                    <div class="card-body">
                        <fieldset class="mb-3">
                            <legend class="visually-hidden">Araç seçimi</legend>
                            @foreach (['existing' => 'Kayıtlı araç', 'new_vehicle' => 'Yeni araç, kayıtlı müşteri', 'new_both' => 'Yeni araç ve yeni müşteri'] as $value => $label)
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="vehicle_mode" id="vehicle_mode_{{ $value }}" value="{{ $value }}" @checked($mode === $value) data-intake-mode>
                                    <label class="form-check-label" for="vehicle_mode_{{ $value }}">{{ $label }}</label>
                                </div>
                            @endforeach
                        </fieldset>

                        <div data-intake-panel="existing">
                            <label for="lookup_plate" class="form-label">Plaka</label>
                            <div class="input-group">
                                <input id="lookup_plate" class="form-control text-uppercase @error('vehicle_id') is-invalid @enderror" placeholder="34 ABC 123" maxlength="20" autocomplete="off"
                                       value="{{ old('lookup_plate', $prefill?->plateForDisplay()) }}" name="lookup_plate" data-plate-input>
                                <button type="button" class="btn btn-outline-primary" data-plate-search>Ara</button>
                            </div>
                            <input type="hidden" name="vehicle_id" value="{{ old('vehicle_id', $prefill?->id) }}" data-vehicle-id>
                            @error('vehicle_id')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                            <div class="mt-2 small" data-vehicle-info aria-live="polite">
                                @if ($prefill)
                                    <div class="border rounded p-2 bg-light">
                                        <strong>{{ $prefill->plateForDisplay() }}</strong> · {{ $prefill->description() ?: '—' }}<br>
                                        {{ $prefill->customer?->display_name }} · {{ $prefill->customer?->customer_no }}
                                        @if ($prefill->current_km !== null)<br>Son km: {{ number_format($prefill->current_km, 0, ',', '.') }}@endif
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div data-intake-panel="new_vehicle" class="position-relative mb-3" data-customer-lookup="{{ route('panel.customers.lookup') }}">
                            <label class="form-label" for="customer_label">Aracın sahibi (kayıtlı müşteri)</label>
                            <input type="hidden" name="customer_id" value="{{ old('customer_id') }}" data-lookup-value>
                            <input type="search" id="customer_label" name="customer_label" value="{{ old('customer_label') }}" class="form-control @error('customer_id') is-invalid @enderror"
                                   placeholder="Müşteri adı, telefon veya müşteri no yazın" autocomplete="off" data-lookup-input>
                            @error('customer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="list-group shadow-sm osp-lookup-results" data-lookup-results></div>
                        </div>

                        <div data-intake-panel="new_both" class="row g-3 mb-3" data-customer-form>
                            <div class="col-12 fw-semibold small">Yeni müşteri</div>
                            @include('panel.customers._fields', ['p' => 'new_customer', 'customer' => null, 'compact' => true, 'branches' => collect()])
                        </div>

                        <div data-intake-panel="new_vehicle new_both" class="row g-3">
                            <div class="col-12 fw-semibold small">Yeni araç</div>
                            <div class="col-md-5">
                                <label for="nv_plate" class="form-label">Plaka</label>
                                <input id="nv_plate" name="new_vehicle[plate]" value="{{ old('new_vehicle.plate') }}" class="form-control text-uppercase @error('new_vehicle.plate') is-invalid @enderror" maxlength="20" autocomplete="off" data-new-plate>
                                @error('new_vehicle.plate')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="checkbox" name="new_vehicle[foreign_plate]" value="1" id="nv_foreign" @checked(old('new_vehicle.foreign_plate'))>
                                    <label class="form-check-label small" for="nv_foreign">Yabancı veya özel plaka</label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label for="nv_brand" class="form-label">Marka</label>
                                <select id="nv_brand" name="new_vehicle[brand_id]" class="form-select" data-brand-select data-models='@json($modelsByBrand)'>
                                    <option value="">—</option>
                                    @foreach ($brands as $brand)
                                        <option value="{{ $brand->id }}" @selected((int) old('new_vehicle.brand_id') === $brand->id)>{{ $brand->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label for="nv_year" class="form-label">Model yılı</label>
                                <input id="nv_year" name="new_vehicle[model_year]" type="number" min="1950" max="{{ now()->year + 1 }}" value="{{ old('new_vehicle.model_year') }}" class="form-control @error('new_vehicle.model_year') is-invalid @enderror">
                                @error('new_vehicle.model_year')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-5">
                                <label for="nv_model" class="form-label">Model</label>
                                <input id="nv_model" name="new_vehicle[model_name]" list="model-options" value="{{ old('new_vehicle.model_name') }}" class="form-control @error('new_vehicle.model_name') is-invalid @enderror" maxlength="100" autocomplete="off">
                                <datalist id="model-options" data-model-options></datalist>
                                @error('new_vehicle.model_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-4">
                                <label for="nv_fuel" class="form-label">Yakıt</label>
                                <select id="nv_fuel" name="new_vehicle[fuel_type]" class="form-select">
                                    <option value="">—</option>
                                    @foreach ($fuelTypes as $fuelType)
                                        <option value="{{ $fuelType->value }}" @selected(old('new_vehicle.fuel_type') === $fuelType->value)>{{ $fuelType->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label for="nv_color" class="form-label">Renk</label>
                                <input id="nv_color" name="new_vehicle[color]" value="{{ old('new_vehicle.color') }}" class="form-control" maxlength="40">
                            </div>
                            <div class="col-md-6">
                                <label for="nv_vin" class="form-label">Şasi no</label>
                                <input id="nv_vin" name="new_vehicle[vin]" value="{{ old('new_vehicle.vin') }}" class="form-control text-uppercase @error('new_vehicle.vin') is-invalid @enderror" maxlength="25" autocomplete="off">
                                @error('new_vehicle.vin')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>

                        <div class="alert alert-warning small mt-3 mb-0" data-open-service-warning @unless ($errors->has('confirm_open_service')) hidden @endunless>
                            <span data-open-service-text>@error('confirm_open_service'){{ $message }}@enderror</span>
                            <div class="form-check mt-1">
                                <input class="form-check-input" type="checkbox" name="confirm_open_service" value="1" id="confirm_open_service" @checked(old('confirm_open_service'))>
                                <label class="form-check-label" for="confirm_open_service">Biliyorum, yine de yeni servis aç</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header">2. Servis bilgileri</div>
                    <div class="card-body row g-3">
                        <div class="col-md-4">
                            <label for="intake_km" class="form-label">Giriş kilometresi</label>
                            <input id="intake_km" name="intake_km" type="number" min="0" inputmode="numeric" value="{{ old('intake_km') }}" class="form-control @error('intake_km') is-invalid @enderror">
                            @error('intake_km')
                                <div class="invalid-feedback">{{ $message }}</div>
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="checkbox" name="confirm_km_rollback" value="1" id="confirm_km_rollback">
                                    <label class="form-check-label small" for="confirm_km_rollback">Düşük kilometre doğru, kaydet</label>
                                </div>
                            @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="priority" class="form-label">Öncelik</label>
                            <select id="priority" name="priority" class="form-select">
                                @foreach ($priorities as $priority)
                                    <option value="{{ $priority->value }}" @selected(old('priority', 'normal') === $priority->value)>{{ $priority->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="promised_at" class="form-label">Tahmini teslim</label>
                            <input id="promised_at" name="promised_at" type="datetime-local" value="{{ old('promised_at') }}" class="form-control @error('promised_at') is-invalid @enderror">
                            @error('promised_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12">
                            <label for="complaint" class="form-label">Müşteri şikayeti / istenen işler</label>
                            <textarea id="complaint" name="complaint" rows="3" class="form-control @error('complaint') is-invalid @enderror" maxlength="5000" required>{{ old('complaint', $appointment?->requested_work) }}</textarea>
                            @error('complaint')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="advisor_id" class="form-label">Servis danışmanı</label>
                            <select id="advisor_id" name="advisor_id" class="form-select">
                                <option value="">— Ben ({{ $currentEmployee->fullName() }})</option>
                                @foreach ($advisors as $advisor)
                                    @continue($advisor->id === $currentEmployee->id)
                                    <option value="{{ $advisor->id }}" @selected((int) old('advisor_id') === $advisor->id)>{{ $advisor->fullName() }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-5">
                <div class="card mb-3">
                    <div class="card-header">3. Ön kontrol</div>
                    <div class="card-body">
                        <div class="mb-2" role="radiogroup" aria-label="İşaretlenecek hasar türü">
                            @foreach ($damageTypes as $value => $label)
                                <input type="radio" class="btn-check" name="damage_tool" id="damage_tool_{{ $value }}" value="{{ $value }}" @checked($loop->first) data-damage-tool form="none">
                                <label class="btn btn-sm btn-outline-secondary" for="damage_tool_{{ $value }}">{{ $label }}</label>
                            @endforeach
                        </div>
                        <div class="row g-2">
                            <div class="col-sm-6">
                                @include('panel.services._vehicle_diagram', ['marks' => $marksByZone, 'interactive' => true])
                            </div>
                            <div class="col-sm-6">
                                <details class="small" @if ($oldMarks !== []) open @endif>
                                    <summary>Hasar tablosu</summary>
                                    <table class="table table-sm mb-0 osp-damage-table">
                                        <thead><tr><th scope="col">Bölge</th>@foreach ($damageTypes as $label)<th scope="col" class="text-center">{{ mb_substr($label, 0, 1) }}</th>@endforeach</tr></thead>
                                        <tbody>
                                            @foreach ($damageZones as $zone => $zoneLabel)
                                                <tr>
                                                    <th scope="row" class="fw-normal">{{ $zoneLabel }}</th>
                                                    @foreach ($damageTypes as $type => $typeLabel)
                                                        <td class="text-center">
                                                            <input type="checkbox" class="form-check-input" name="hasar[]" value="{{ $zone }}:{{ $type }}" aria-label="{{ $zoneLabel }}: {{ $typeLabel }}"
                                                                   @checked(in_array($zone.':'.$type, $oldMarks, true)) data-damage-input="{{ $zone }}" data-damage-type="{{ $type }}">
                                                        </td>
                                                    @endforeach
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </details>
                            </div>
                        </div>
                        <hr>
                        <label for="fuel_level" class="form-label">Yakıt seviyesi: <span data-fuel-output>{{ $fuel }}/8</span></label>
                        <input type="range" class="form-range" id="fuel_level" name="fuel_level" min="0" max="8" step="1" value="{{ $fuel }}" data-fuel-input>
                        <label for="items_left" class="form-label mt-2">Araçta bırakılan eşyalar</label>
                        <textarea id="items_left" name="items_left" rows="2" class="form-control" maxlength="2000" placeholder="Örn. stepne, kriko, çocuk koltuğu">{{ old('items_left') }}</textarea>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header">4. Fotoğraf ve müşteri imzası</div>
                    <div class="card-body">
                        <label for="photos" class="form-label">Fotoğraf ve belgeler</label>
                        <input type="file" id="photos" name="photos[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf" class="form-control @error('photos') is-invalid @enderror @error('photos.*') is-invalid @enderror">
                        <div class="form-text">JPEG, PNG, WebP veya PDF; dosya başına en fazla 15 MB. Fotoğraflar küçültülür, konum bilgisi silinir.</div>
                        @error('photos')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        @error('photos.*')<div class="invalid-feedback">{{ $message }}</div>@enderror

                        <div class="mt-3" data-signature>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="form-label mb-0">Müşteri imzası {{ $signatureRequired ? '(zorunlu)' : '(isteğe bağlı)' }}</span>
                                <button type="button" class="btn btn-sm btn-link" data-signature-clear>Temizle</button>
                            </div>
                            <canvas class="osp-signature border rounded w-100 @error('signature') border-danger @enderror" height="160" aria-label="İmza alanı: parmakla veya fareyle imzalayın" data-signature-pad></canvas>
                            <input type="hidden" name="signature" value="" data-signature-value>
                            @error('signature')<div class="text-danger small">{{ $message }}</div>@enderror
                            <div class="form-text">Müşteri, aracın yukarıdaki durumla teslim alındığını imzasıyla onaylar.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('panel.services.index') }}" class="btn btn-outline-secondary">Vazgeç</a>
            <button type="submit" class="btn btn-primary">Servis kaydını aç</button>
        </div>
    </form>
@endsection
