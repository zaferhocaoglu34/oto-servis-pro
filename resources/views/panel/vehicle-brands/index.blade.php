@extends('layouts.panel')

@section('title', 'Araç markaları ve modelleri')

@section('content')
    <form method="POST" action="{{ route('panel.brands.store') }}" class="d-flex gap-2 mb-3" style="max-width: 480px" novalidate>
        @csrf
        <input name="name" class="form-control @error('name') is-invalid @enderror" placeholder="Listede olmayan marka" maxlength="100" aria-label="Yeni marka">
        <button class="btn btn-primary text-nowrap">Marka ekle</button>
        @error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    </form>
    <p class="small text-secondary">Modeller araç kaydında yazıldıkça listeye eklenir. Pasif marka ve modeller yeni araçlarda seçilemez; eski kayıtlar etkilenmez.</p>
    <div class="accordion" id="brands">
        @foreach ($brands as $brand)
            <div class="accordion-item">
                <h2 class="accordion-header">
                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#brand-{{ $brand->id }}" aria-expanded="false">
                        {{ $brand->name }}
                        <span class="badge text-bg-light ms-2">{{ $brand->models->count() }} model</span>
                        @unless ($brand->is_active)<span class="badge text-bg-secondary ms-2">Pasif</span>@endunless
                        @if ($brand->source === \App\Modules\Vehicle\Models\VehicleBrand::SOURCE_TENANT)<span class="badge text-bg-info ms-2">İşletme ekledi</span>@endif
                    </button>
                </h2>
                <div id="brand-{{ $brand->id }}" class="accordion-collapse collapse" data-bs-parent="#brands">
                    <div class="accordion-body">
                        <ul class="list-group mb-3">
                            @forelse ($brand->models as $model)
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <span>{{ $model->name }} @unless ($model->is_active)<span class="badge text-bg-secondary">Pasif</span>@endunless</span>
                                    <form method="POST" action="{{ route('panel.brands.models.toggle', [$brand, $model]) }}">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $model->is_active ? 'Pasifleştir' : 'Kullanıma aç' }}</button></form>
                                </li>
                            @empty
                                <li class="list-group-item small text-secondary">Henüz model yok.</li>
                            @endforelse
                        </ul>
                        <div class="d-flex flex-wrap gap-2 justify-content-between">
                            <form method="POST" action="{{ route('panel.brands.models.store', $brand) }}" class="d-flex gap-2">
                                @csrf
                                <input name="model_name" class="form-control form-control-sm" placeholder="Model adı" maxlength="100" aria-label="Model adı">
                                <button class="btn btn-sm btn-outline-primary text-nowrap">Model ekle</button>
                            </form>
                            <form method="POST" action="{{ route('panel.brands.toggle', $brand) }}">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $brand->is_active ? 'Markayı pasifleştir' : 'Markayı kullanıma aç' }}</button></form>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
