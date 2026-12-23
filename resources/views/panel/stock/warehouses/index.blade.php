@extends('layouts.panel')

@section('title', 'Depolar')

@section('content')
    @include('panel.stock._nav')
    @php($writable = $canManage && ! $panelRestricted)
    <p class="small text-secondary">Her şubenin bir varsayılan deposu vardır; servis parçaları servisin şubesinin deposundan düşer. Depolar arası aktarım için Transferler ekranını kullanın.</p>
    @error('form')<div class="alert alert-danger">{{ $message }}</div>@enderror
    @error('is_active')<div class="alert alert-danger">{{ $message }}</div>@enderror
    <div class="row g-3">
        <div class="{{ $writable ? 'col-xl-8' : 'col-12' }}">
            <div class="card">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Kod</th><th>Ad</th><th>Şube</th><th class="text-end">Stoklu ürün</th><th>Durum</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($warehouses as $warehouse)
                            <tr class="{{ $warehouse->is_active ? '' : 'text-secondary' }}">
                                <td class="fw-semibold">{{ $warehouse->code }}</td>
                                <td>{{ $warehouse->name }} @if ($warehouse->is_default)<span class="badge text-bg-primary">Varsayılan</span>@endif</td>
                                <td>{{ $warehouse->branch?->name }}</td>
                                <td class="text-end"><a href="{{ route('panel.stock.movements.index', ['depo' => $warehouse->code]) }}">{{ $warehouse->product_count }}</a></td>
                                <td>{{ $warehouse->is_active ? 'Etkin' : 'Pasif' }}</td>
                                <td class="text-end">
                                    @if ($writable)
                                        <details class="d-inline-block osp-action">
                                            <summary class="btn btn-sm btn-link p-0">Düzenle</summary>
                                            <form method="POST" action="{{ route('panel.stock.warehouses.update', $warehouse) }}" class="card card-body mt-1 text-start" style="min-width: 260px">
                                                @csrf @method('PUT')
                                                <input name="name" value="{{ $warehouse->name }}" class="form-control form-control-sm mb-1" maxlength="100" aria-label="Ad" required>
                                                <input type="hidden" name="is_default" value="0">
                                                <div class="form-check small"><input class="form-check-input" type="checkbox" name="is_default" value="1" id="d{{ $warehouse->id }}" @checked($warehouse->is_default)><label class="form-check-label" for="d{{ $warehouse->id }}">Şubenin varsayılan deposu</label></div>
                                                <input type="hidden" name="is_active" value="0">
                                                <div class="form-check small mb-1"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="a{{ $warehouse->id }}" @checked($warehouse->is_active)><label class="form-check-label" for="a{{ $warehouse->id }}">Etkin</label></div>
                                                <button class="btn btn-sm btn-primary">Kaydet</button>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @if ($writable)
            <div class="col-xl-4">
                <form method="POST" action="{{ route('panel.stock.warehouses.store') }}" class="card" novalidate>
                    @csrf
                    <div class="card-header">Yeni depo</div>
                    <div class="card-body row g-2">
                        <div class="col-12">
                            <label class="form-label small" for="branch_id">Şube</label>
                            <select id="branch_id" name="branch_id" class="form-select form-select-sm @error('branch_id') is-invalid @enderror">
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected((int) old('branch_id') === $branch->id)>{{ $branch->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="form-label small" for="code">Kod</label>
                            <input id="code" name="code" value="{{ old('code') }}" class="form-control form-control-sm text-uppercase @error('code') is-invalid @enderror" maxlength="20">
                            @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-8">
                            <label class="form-label small" for="name">Ad</label>
                            <input id="name" name="name" value="{{ old('name') }}" class="form-control form-control-sm @error('name') is-invalid @enderror" maxlength="100">
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12">
                            <input type="hidden" name="is_default" value="0">
                            <div class="form-check small"><input class="form-check-input" type="checkbox" name="is_default" value="1" id="new_default"><label class="form-check-label" for="new_default">Şubenin varsayılan deposu yap</label></div>
                        </div>
                        <div class="col-12"><button class="btn btn-sm btn-primary">Ekle</button></div>
                    </div>
                </form>
            </div>
        @endif
    </div>
@endsection
