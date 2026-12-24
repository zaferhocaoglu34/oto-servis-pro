@extends('layouts.panel')

@section('title', 'Servis '.$order->tracking_no)

@section('content')
    @php
        $tz = 'Europe/Istanbul';
        $open = ! $order->status->isClosed() && ! $panelRestricted;
        $vehicle = $order->vehicle;
        $customer = $order->customer;
        $openForm = session('transition_to');
        $plainTransitions = collect($transitions)->reject(fn ($s) => in_array($s, [
            \App\Modules\Service\Enums\ServiceStatus::AwaitingApproval,
            \App\Modules\Service\Enums\ServiceStatus::Delivered,
            \App\Modules\Service\Enums\ServiceStatus::Cancelled,
        ], true));
        $canDeliver = in_array(\App\Modules\Service\Enums\ServiceStatus::Delivered, $transitions, true);
        $canCancel = in_array(\App\Modules\Service\Enums\ServiceStatus::Cancelled, $transitions, true);
        $canRequestApproval = $manages && $order->status->canMoveTo(\App\Modules\Service\Enums\ServiceStatus::AwaitingApproval) && $draftCount > 0;
        $marks = [];
        foreach ($order->inspection?->damage_marks ?? [] as $mark) {
            $marks[$mark['zone']][] = $mark['type'];
        }
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">
                {{ $order->tracking_no }}
                <span class="badge text-bg-{{ $order->status->badge() }} align-middle">{{ $order->status->label() }}</span>
                @if ($order->priority === \App\Modules\Service\Enums\ServicePriority::Urgent)<span class="badge text-bg-danger align-middle">Acil</span>@endif
            </h1>
            <div class="small text-secondary">
                Kabul {{ $order->received_at->timezone($tz)->format('d.m.Y H:i') }} · {{ $order->branch?->name }}
                @if ($order->promised_at) · Tahmini teslim {{ $order->promised_at->timezone($tz)->format('d.m.Y H:i') }}@endif
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('panel.services.print', $order) }}" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener">İş emri yazdır</a>
            @if ($manages && $open)
                <a href="{{ route('panel.services.edit', $order) }}" class="btn btn-sm btn-outline-primary">Düzenle</a>
            @endif
        </div>
    </div>

    @if ($open && ($plainTransitions->isNotEmpty() || $canDeliver || $canCancel || $canRequestApproval))
        <div class="card mb-3">
            <div class="card-body d-flex flex-wrap gap-2 align-items-start">
                @foreach ($plainTransitions as $target)
                    <form method="POST" action="{{ route('panel.services.transition', $order) }}">
                        @csrf
                        <input type="hidden" name="to" value="{{ $target->value }}">
                        <input type="hidden" name="lock_version" value="{{ $order->lock_version }}">
                        <button type="submit" class="btn btn-sm {{ $target === \App\Modules\Service\Enums\ServiceStatus::Ready ? 'btn-success' : 'btn-outline-primary' }}">→ {{ $target->label() }}</button>
                    </form>
                @endforeach

                @if ($canRequestApproval)
                    <details class="osp-action" @if ($errors->has('approval') && ! $pendingApproval) open @endif>
                        <summary class="btn btn-sm btn-outline-warning">Müşteri onayı iste</summary>
                        <form method="POST" action="{{ route('panel.services.approvals.store', $order) }}" class="card card-body mt-2" style="min-width: 320px">
                            @csrf
                            <input type="hidden" name="lock_version" value="{{ $order->lock_version }}">
                            <label class="form-label small" for="approval_description">Müşteriye sorulan işler</label>
                            <textarea id="approval_description" name="description" rows="2" class="form-control form-control-sm" maxlength="500" required>{{ old('description', $order->items->where('status', \App\Modules\Service\Enums\LineStatus::Draft)->pluck('description')->implode(', ')) }}</textarea>
                            <label class="form-label small mt-2" for="approval_channel">Kanal</label>
                            <select id="approval_channel" name="channel" class="form-select form-select-sm">
                                @foreach ($channels as $channel)
                                    <option value="{{ $channel->value }}">{{ $channel->label() }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-sm btn-warning mt-2">Onay iste ({{ $draftCount }} satır)</button>
                        </form>
                    </details>
                @endif

                @if ($canDeliver)
                    <details class="osp-action" @if ($openForm === 'delivered') open @endif>
                        <summary class="btn btn-sm btn-success">Teslim et</summary>
                        <form method="POST" action="{{ route('panel.services.transition', $order) }}" class="card card-body mt-2" style="min-width: 320px" novalidate>
                            @csrf
                            <input type="hidden" name="to" value="delivered">
                            <input type="hidden" name="lock_version" value="{{ $order->lock_version }}">
                            <label class="form-label small" for="delivered_to_name">Teslim alan kişi</label>
                            <input id="delivered_to_name" name="delivered_to_name" value="{{ old('delivered_to_name', $customer?->display_name) }}" class="form-control form-control-sm @error('delivered_to_name') is-invalid @enderror" maxlength="150">
                            @error('delivered_to_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <label class="form-label small mt-2" for="delivery_km">Teslim kilometresi</label>
                            <input id="delivery_km" name="delivery_km" type="number" min="0" value="{{ old('delivery_km', $vehicle?->current_km) }}" class="form-control form-control-sm @error('delivery_km') is-invalid @enderror">
                            @error('delivery_km')
                                <div class="invalid-feedback">{{ $message }}</div>
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="checkbox" name="confirm_km_rollback" value="1" id="delivery_confirm_km">
                                    <label class="form-check-label small" for="delivery_confirm_km">Düşük kilometre doğru, kaydet</label>
                                </div>
                            @enderror
                            <div class="form-text">Ücret ve ödeme Aşama 8'de bu adıma eklenecek.</div>
                            <button type="submit" class="btn btn-sm btn-success mt-2">Teslim edildi olarak kaydet</button>
                        </form>
                    </details>
                @endif

                @if ($canCancel)
                    <details class="osp-action ms-auto" @if ($openForm === 'cancelled') open @endif>
                        <summary class="btn btn-sm btn-outline-danger">Servisi iptal et</summary>
                        <form method="POST" action="{{ route('panel.services.transition', $order) }}" class="card card-body mt-2" style="min-width: 320px" novalidate>
                            @csrf
                            <input type="hidden" name="to" value="cancelled">
                            <input type="hidden" name="lock_version" value="{{ $order->lock_version }}">
                            <label class="form-label small" for="cancel_reason">İptal nedeni</label>
                            <input id="cancel_reason" name="reason" value="{{ old('reason') }}" class="form-control form-control-sm @error('reason') is-invalid @enderror" maxlength="255" required>
                            @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <button type="submit" class="btn btn-sm btn-danger mt-2">İptal et</button>
                        </form>
                    </details>
                @endif
            </div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card mb-3">
                <div class="card-body row g-3 small">
                    <div class="col-md-6">
                        <div class="text-secondary">Araç</div>
                        @if ($vehicle)
                            @if (\App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, ['arac.goruntule']))
                                <a href="{{ route('panel.vehicles.show', $vehicle) }}" class="fw-semibold">{{ $vehicle->plateForDisplay() }}</a>
                            @else
                                <span class="fw-semibold">{{ $vehicle->plateForDisplay() }}</span>
                            @endif
                            · {{ $vehicle->description() ?: '—' }}
                        @endif
                        <div>Giriş km: {{ $order->intake_km !== null ? number_format($order->intake_km, 0, ',', '.') : '—' }}
                            @if ($order->delivery_km !== null) · Teslim km: {{ number_format($order->delivery_km, 0, ',', '.') }}@endif</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-secondary">Müşteri</div>
                        @if ($customer)
                            @if (\App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, ['musteri.goruntule']))
                                <a href="{{ route('panel.customers.show', $customer) }}" class="fw-semibold">{{ $customer->display_name }}</a>
                            @else
                                <span class="fw-semibold">{{ $customer->display_name }}</span>
                            @endif
                            <span class="text-secondary">· {{ $customer->customer_no }}</span>
                            @if ($manages && $customer->phoneForDisplay())<div>{{ $customer->phoneForDisplay() }}</div>@endif
                        @endif
                    </div>
                    <div class="col-md-6">
                        <div class="text-secondary">Servis danışmanı</div>
                        {{ $order->advisor?->fullName() ?? '—' }}
                    </div>
                    @if ($order->delivered_at)
                        <div class="col-md-6">
                            <div class="text-secondary">Teslim</div>
                            {{ $order->delivered_at->timezone($tz)->format('d.m.Y H:i') }} · {{ $order->delivered_to_name }}
                        </div>
                    @endif
                    @if ($order->cancelled_at)
                        <div class="col-md-6">
                            <div class="text-secondary">İptal</div>
                            {{ $order->cancelled_at->timezone($tz)->format('d.m.Y H:i') }} · {{ $order->cancel_reason }}
                        </div>
                    @endif
                    <div class="col-12">
                        <div class="text-secondary">Müşteri şikayeti</div>
                        <div style="white-space: pre-line">{{ $order->complaint }}</div>
                    </div>
                    <div class="col-12">
                        <div class="text-secondary">Arıza tespiti</div>
                        @if ($works && $open)
                            <form method="POST" action="{{ route('panel.services.diagnosis', $order) }}">
                                @csrf
                                <textarea name="diagnosis" rows="2" class="form-control form-control-sm @error('diagnosis') is-invalid @enderror" maxlength="5000" aria-label="Arıza tespiti">{{ old('diagnosis', $order->diagnosis) }}</textarea>
                                @error('diagnosis')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <button type="submit" class="btn btn-sm btn-outline-primary mt-1">Tespiti kaydet</button>
                            </form>
                        @else
                            <div style="white-space: pre-line">{{ $order->diagnosis ?: '—' }}</div>
                        @endif
                    </div>
                    @if ($manages && $order->internal_note)
                        <div class="col-12">
                            <div class="text-secondary">İç not</div>
                            <div style="white-space: pre-line">{{ $order->internal_note }}</div>
                        </div>
                    @endif
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between">
                    <span>İşler ve parçalar</span>
                    @if ($draftCount > 0)<span class="badge text-bg-warning">{{ $draftCount }} satır onay bekliyor</span>@endif
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Tür</th><th>Açıklama</th><th class="text-end">Miktar</th><th>Teknisyen</th><th>Durum</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($order->items as $line)
                                @php($mine = $manages || $line->technician_id === $currentEmployee->id)
                                <tr class="{{ $line->status === \App\Modules\Service\Enums\LineStatus::Cancelled ? 'text-decoration-line-through text-secondary' : '' }}">
                                    <td>{{ $line->line_type->label() }}</td>
                                    <td>
                                        {{ $line->description }}
                                        @if ($line->product)<div class="small text-secondary">{{ $line->product->sku }}{{ $line->warehouse ? ' · '.$line->warehouse->name : '' }}</div>@endif
                                    </td>
                                    <td class="text-end">{{ $line->quantityForDisplay() }}</td>
                                    <td>
                                        @if ($manages && $open && $line->status !== \App\Modules\Service\Enums\LineStatus::Cancelled)
                                            <form method="POST" action="{{ route('panel.services.lines.assign', [$order, $line]) }}" class="d-flex gap-1">
                                                @csrf
                                                <select name="technician_id" class="form-select form-select-sm" aria-label="Teknisyen" data-autosubmit>
                                                    <option value="">—</option>
                                                    @foreach ($technicians as $technician)
                                                        <option value="{{ $technician->id }}" @selected($line->technician_id === $technician->id)>{{ $technician->fullName() }}</option>
                                                    @endforeach
                                                </select>
                                                <noscript><button type="submit" class="btn btn-sm btn-outline-secondary">Ata</button></noscript>
                                            </form>
                                        @else
                                            {{ $line->technician?->fullName() ?? '—' }}
                                        @endif
                                    </td>
                                    <td><span class="badge text-bg-{{ $line->status->badge() }}">{{ $line->status->label() }}</span></td>
                                    <td class="text-end text-nowrap">
                                        @if ($open && $works && $mine && $line->status === \App\Modules\Service\Enums\LineStatus::Draft)
                                            <details class="d-inline-block osp-action">
                                                <summary class="btn btn-sm btn-link p-0">Düzenle</summary>
                                                <form method="POST" action="{{ route('panel.services.lines.update', [$order, $line]) }}" class="card card-body mt-1 text-start" style="min-width: 280px">
                                                    @csrf @method('PUT')
                                                    <input name="description" value="{{ $line->description }}" class="form-control form-control-sm mb-1" maxlength="255" aria-label="Açıklama">
                                                    <input name="quantity" value="{{ $line->quantityForDisplay() }}" class="form-control form-control-sm mb-1" inputmode="decimal" aria-label="Miktar">
                                                    <button type="submit" class="btn btn-sm btn-primary">Kaydet</button>
                                                </form>
                                            </details>
                                            <form method="POST" action="{{ route('panel.services.lines.destroy', [$order, $line]) }}" class="d-inline">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-link text-danger p-0 ms-2">Sil</button>
                                            </form>
                                        @elseif ($open && $manages && $line->status === \App\Modules\Service\Enums\LineStatus::Approved)
                                            <form method="POST" action="{{ route('panel.services.lines.cancel', [$order, $line]) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-link text-danger p-0">İptal</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-secondary small">Henüz iş veya parça eklenmedi.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($open && $works)
                    <form method="POST" action="{{ route('panel.services.lines.store', $order) }}" class="card-footer row g-2 align-items-end" novalidate data-line-entry data-products-url="{{ route('panel.services.lines.products', $order) }}">
                        @csrf
                        <div class="col-md-2">
                            <label class="form-label small" for="line_type">Tür</label>
                            <select id="line_type" name="line_type" class="form-select form-select-sm">
                                @foreach ($lineTypes as $type)
                                    <option value="{{ $type->value }}" @selected(old('line_type') === $type->value)>{{ $type->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small" for="labor_definition_id">İşçilik tanımı</label>
                            <select id="labor_definition_id" name="labor_definition_id" class="form-select form-select-sm @error('labor_definition_id') is-invalid @enderror">
                                <option value="">—</option>
                                @foreach ($laborDefinitions as $definition)
                                    <option value="{{ $definition->id }}" @selected((int) old('labor_definition_id') === $definition->id)>{{ $definition->code }} · {{ $definition->name }}</option>
                                @endforeach
                            </select>
                            @error('labor_definition_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3" data-part-field>
                            <label class="form-label small" for="product_code">Parça (stok kodu, ad veya barkod)</label>
                            <input id="product_code" name="product_code" value="{{ old('product_code') }}" list="service-product-options" class="form-control form-control-sm @error('product_code') is-invalid @enderror @error('product_id') is-invalid @enderror @error('warehouse_id') is-invalid @enderror" autocomplete="off" data-scanner-field data-product-search>
                            <datalist id="service-product-options"></datalist>
                            @error('product_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            @error('product_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            @error('warehouse_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text" data-product-availability></div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small" for="line_description">Açıklama</label>
                            <input id="line_description" name="description" value="{{ old('description') }}" class="form-control form-control-sm @error('description') is-invalid @enderror" maxlength="255">
                            @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-1">
                            <label class="form-label small" for="line_quantity">Miktar</label>
                            <input id="line_quantity" name="quantity" value="{{ old('quantity', '1') }}" class="form-control form-control-sm @error('quantity') is-invalid @enderror" inputmode="decimal">
                            @error('quantity')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        @if ($manages)
                            <div class="col-md-2">
                                <label class="form-label small" for="line_technician">Teknisyen</label>
                                <select id="line_technician" name="technician_id" class="form-select form-select-sm">
                                    <option value="">—</option>
                                    @foreach ($technicians as $technician)
                                        <option value="{{ $technician->id }}" @selected((int) old('technician_id') === $technician->id)>{{ $technician->fullName() }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="col-md-1"><button type="submit" class="btn btn-sm btn-primary w-100">Ekle</button></div>
                        <div class="col-12 form-text">Parça satırında stoktan ürün seçin (barkod okuyucu da çalışır); açıklama boşsa ürün adı yazılır. Parça, satır onaylanınca servisin şubesinin deposundan düşer. Stok kartı olmayan parça yalnız açıklamayla girilebilir. Fiyatlar Aşama 8'de.</div>
                    </form>
                @endif
            </div>

            <div class="card mb-3">
                <div class="card-header">Fotoğraf ve belgeler ({{ $order->documents->count() }}/{{ \App\Modules\Core\Support\TenantDocuments::MAX_PER_OWNER }})</div>
                <div class="card-body">
                    <div class="d-flex flex-wrap gap-2">
                        @forelse ($order->documents as $document)
                            <div class="border rounded p-1 text-center small" style="width: 128px">
                                @if (str_starts_with($document->mime_type, 'image/'))
                                    <a href="{{ $documentLinks[$document->id] }}" target="_blank" rel="noopener"><img src="{{ $documentLinks[$document->id] }}" alt="{{ $document->original_name }}" class="img-fluid rounded" loading="lazy" style="max-height: 96px"></a>
                                @else
                                    <a href="{{ $documentLinks[$document->id] }}" target="_blank" rel="noopener" class="d-block py-4">PDF</a>
                                @endif
                                <div class="text-truncate" title="{{ $document->original_name }}">{{ $document->original_name }}</div>
                                @if ($open && ($manages || $document->uploaded_by === $currentEmployee->id))
                                    <form method="POST" action="{{ route('panel.services.documents.destroy', [$order, $document]) }}">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-link text-danger p-0">Sil</button>
                                    </form>
                                @endif
                            </div>
                        @empty
                            <div class="text-secondary small">Dosya yok.</div>
                        @endforelse
                    </div>
                    @if ($open && $works)
                        <form method="POST" action="{{ route('panel.services.documents.store', $order) }}" enctype="multipart/form-data" class="d-flex gap-2 mt-3">
                            @csrf
                            <input type="file" name="files[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf" class="form-control form-control-sm" aria-label="Dosya seç">
                            <button type="submit" class="btn btn-sm btn-outline-primary text-nowrap">Yükle</button>
                        </form>
                        <div class="form-text">Bağlantılar 5 dakika geçerlidir; sayfayı yenileyince yenilenir.</div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card mb-3">
                <div class="card-header">Ön kontrol</div>
                <div class="card-body small">
                    @include('panel.services._vehicle_diagram', ['marks' => $marks, 'interactive' => false])
                    <div class="mt-2">Yakıt: {{ $order->inspection?->fuel_level !== null ? $order->inspection->fuel_level.'/8' : '—' }}</div>
                    <div>Bırakılan eşyalar: {{ $order->inspection?->items_left ?: '—' }}</div>
                    <div class="mt-2">Müşteri imzası:
                        @if ($signatureUrl)
                            <img src="{{ $signatureUrl }}" alt="Müşteri imzası" class="img-fluid border rounded bg-white d-block mt-1" style="max-height: 90px">
                            <span class="text-secondary">{{ $order->inspection?->signed_at?->timezone($tz)->format('d.m.Y H:i') }}</span>
                        @else
                            <span class="text-secondary">yok</span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header">Müşteri onayları</div>
                <ul class="list-group list-group-flush small">
                    @forelse ($order->approvals as $approval)
                        <li class="list-group-item">
                            <div class="d-flex justify-content-between">
                                <span>{{ $approval->requested_at->timezone($tz)->format('d.m.Y H:i') }} · {{ $approval->channel->label() }}</span>
                                <span class="badge text-bg-{{ $approval->status->badge() }}">{{ $approval->status->label() }}</span>
                            </div>
                            <div>{{ $approval->description }}</div>
                            @if ($approval->note)<div class="text-secondary">Not: {{ $approval->note }}</div>@endif
                            @if ($manages && $open && $approval->status === \App\Modules\Service\Enums\ApprovalStatus::Pending)
                                <form method="POST" action="{{ route('panel.services.approvals.respond', [$order, $approval]) }}" class="mt-2">
                                    @csrf
                                    <input name="note" class="form-control form-control-sm mb-1" maxlength="500" placeholder="Not (isteğe bağlı)" aria-label="Onay notu">
                                    <button type="submit" name="decision" value="approved" class="btn btn-sm btn-success">Müşteri onayladı</button>
                                    <button type="submit" name="decision" value="rejected" class="btn btn-sm btn-outline-danger">Reddetti</button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="list-group-item text-secondary">Onay istenmedi.</li>
                    @endforelse
                </ul>
            </div>

            <div class="card">
                <div class="card-header">Durum geçmişi</div>
                <ul class="list-group list-group-flush small">
                    @foreach ($order->history as $entry)
                        <li class="list-group-item">
                            <div class="d-flex justify-content-between">
                                <span>{{ $entry->from_status ? $entry->from_status->label().' → ' : '' }}<strong>{{ $entry->to_status->label() }}</strong></span>
                                <span class="text-secondary">{{ $entry->created_at->timezone($tz)->format('d.m H:i') }}</span>
                            </div>
                            <div class="text-secondary">{{ $entry->employee?->fullName() }}{{ $entry->note ? ' · '.$entry->note : '' }}</div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
@endsection
