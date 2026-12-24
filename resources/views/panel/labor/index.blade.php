@extends('layouts.panel')

@section('title', 'İşçilik tanımları')

@section('content')
    @php
        $writable = ! $panelRestricted;
        $D = \App\Modules\Core\Support\Decimal::class;
    @endphp
    <p class="small text-secondary">Servis satırlarında seçilen hazır işçilikler. Satıra eklenince buradaki fiyat ve KDV gelir; danışman serviste değiştirebilir. Fiyat iş başınadır, süreyle çarpılmaz.</p>
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Kod</th><th>Ad</th><th>Kategori</th><th class="text-end">Süre (saat)</th><th class="text-end">Fiyat (iş başına)</th><th>Durum</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($definitions as $definition)
                                <tr class="{{ $definition->is_active ? '' : 'text-secondary' }}">
                                    <td class="fw-semibold">{{ $definition->code }}</td>
                                    <td>{{ $definition->name }}</td>
                                    <td>{{ $definition->category?->name ?? '—' }}</td>
                                    <td class="text-end">{{ $definition->standard_hours !== null ? rtrim(rtrim((string) $definition->standard_hours, '0'), '.') : '—' }}</td>
                                    <td class="text-end text-nowrap">{{ \App\Modules\Core\Support\Money::format((string) $definition->unit_price) }}<div class="small text-secondary">{{ $definition->price_includes_vat ? 'KDV dahil' : '+ KDV' }} %{{ $D::forDisplay((string) $definition->vat_rate) }}</div></td>
                                    <td>{{ $definition->is_active ? 'Etkin' : 'Pasif' }}</td>
                                    <td class="text-end text-nowrap">
                                        @if ($writable)
                                            <details class="d-inline-block osp-action">
                                                <summary class="btn btn-sm btn-link p-0">Düzenle</summary>
                                                <form method="POST" action="{{ route('panel.labor.update', $definition) }}" class="card card-body mt-1 text-start" style="min-width: 300px">
                                                    @csrf @method('PUT')
                                                    <input name="name" value="{{ $definition->name }}" class="form-control form-control-sm mb-1" maxlength="255" aria-label="Ad" required>
                                                    <select name="category_id" class="form-select form-select-sm mb-1" aria-label="Kategori">
                                                        <option value="">—</option>
                                                        @foreach ($categories as $category)
                                                            <option value="{{ $category->id }}" @selected($definition->category_id === $category->id)>{{ $category->name }}</option>
                                                        @endforeach
                                                    </select>
                                                    <input name="standard_hours" value="{{ $definition->standard_hours }}" class="form-control form-control-sm mb-1" inputmode="decimal" aria-label="Standart süre (saat)">
                                                    <div class="d-flex gap-1 mb-1">
                                                        <input name="unit_price" value="{{ $D::forInput((string) $definition->unit_price) }}" class="form-control form-control-sm" inputmode="decimal" aria-label="Fiyat (TL)" title="Fiyat (TL)">
                                                        <select name="price_includes_vat" class="form-select form-select-sm" aria-label="KDV"><option value="1" @selected($definition->price_includes_vat)>KDV dahil</option><option value="0" @selected(! $definition->price_includes_vat)>KDV hariç</option></select>
                                                        <input name="vat_rate" value="{{ $D::forInput((string) $definition->vat_rate) }}" class="form-control form-control-sm" style="max-width: 70px" inputmode="decimal" aria-label="KDV oranı (%)" title="KDV oranı (%)">
                                                    </div>
                                                    <button type="submit" class="btn btn-sm btn-primary">Kaydet</button>
                                                </form>
                                            </details>
                                            <form method="POST" action="{{ route('panel.labor.toggle', $definition) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-link p-0 ms-2">{{ $definition->is_active ? 'Pasifleştir' : 'Etkinleştir' }}</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-secondary small">Henüz işçilik tanımı yok.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @if ($writable)
            <div class="col-xl-4">
                <form method="POST" action="{{ route('panel.labor.store') }}" class="card mb-3" novalidate>
                    @csrf
                    <div class="card-header">Yeni işçilik</div>
                    <div class="card-body row g-2">
                        <div class="col-5">
                            <label for="code" class="form-label small">Kod</label>
                            <input id="code" name="code" value="{{ old('code') }}" class="form-control form-control-sm text-uppercase @error('code') is-invalid @enderror" maxlength="30">
                            @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-7">
                            <label for="standard_hours" class="form-label small">Standart süre (saat)</label>
                            <input id="standard_hours" name="standard_hours" value="{{ old('standard_hours') }}" class="form-control form-control-sm @error('standard_hours') is-invalid @enderror" inputmode="decimal">
                            @error('standard_hours')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12">
                            <label for="name" class="form-label small">Ad</label>
                            <input id="name" name="name" value="{{ old('name') }}" class="form-control form-control-sm @error('name') is-invalid @enderror" maxlength="255">
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-5">
                            <label for="unit_price" class="form-label small">Fiyat (TL)</label>
                            <input id="unit_price" name="unit_price" value="{{ old('unit_price') }}" class="form-control form-control-sm @error('unit_price') is-invalid @enderror" inputmode="decimal" placeholder="0,00">
                            @error('unit_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-4">
                            <label for="price_includes_vat" class="form-label small">KDV</label>
                            <select id="price_includes_vat" name="price_includes_vat" class="form-select form-select-sm"><option value="1">Dahil</option><option value="0" @selected(old('price_includes_vat') === '0')>Hariç</option></select>
                        </div>
                        <div class="col-3">
                            <label for="vat_rate" class="form-label small">Oran (%)</label>
                            <input id="vat_rate" name="vat_rate" value="{{ old('vat_rate') }}" class="form-control form-control-sm @error('vat_rate') is-invalid @enderror" inputmode="decimal" placeholder="20">
                            @error('vat_rate')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12">
                            <label for="category_id" class="form-label small">Kategori</label>
                            <select id="category_id" name="category_id" class="form-select form-select-sm">
                                <option value="">—</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected((int) old('category_id') === $category->id)>{{ $category->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="card-footer text-end"><button type="submit" class="btn btn-sm btn-primary">Ekle</button></div>
                </form>
                <form method="POST" action="{{ route('panel.labor.categories.store') }}" class="card" novalidate>
                    @csrf
                    <div class="card-header">Kategoriler</div>
                    <ul class="list-group list-group-flush small">
                        @foreach ($categories as $category)
                            <li class="list-group-item">{{ $category->name }}</li>
                        @endforeach
                    </ul>
                    <div class="card-body d-flex gap-2">
                        <input name="category_name" value="{{ old('category_name') }}" class="form-control form-control-sm @error('category_name') is-invalid @enderror" maxlength="100" placeholder="Yeni kategori" aria-label="Yeni kategori adı">
                        <button type="submit" class="btn btn-sm btn-outline-primary text-nowrap">Ekle</button>
                    </div>
                    @error('category_name')<div class="text-danger small px-3 pb-2">{{ $message }}</div>@enderror
                </form>
            </div>
        @endif
    </div>
@endsection
