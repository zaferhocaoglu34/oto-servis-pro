@extends('layouts.panel')

@section('title', 'Stok hareketleri')

@section('content')
    @include('panel.stock._nav')
    <form method="GET" action="{{ route('panel.stock.movements.index') }}" class="d-flex flex-wrap gap-2 mb-3">
        <select name="tur" class="form-select" style="width: auto" aria-label="Hareket türü">
            <option value="">Tüm türler</option>
            @foreach (\App\Modules\Inventory\Enums\MovementType::cases() as $type)
                <option value="{{ $type->value }}" @selected(($filters['tur'] ?? '') === $type->value)>{{ $type->label() }}</option>
            @endforeach
        </select>
        <select name="depo" class="form-select" style="width: auto" aria-label="Depo">
            <option value="">Tüm depolar</option>
            @foreach ($warehouses as $warehouse)
                <option value="{{ $warehouse->code }}" @selected(($filters['depo'] ?? '') === $warehouse->code)>{{ $warehouse->name }}</option>
            @endforeach
        </select>
        <input type="date" name="baslangic" value="{{ $filters['baslangic'] ?? '' }}" class="form-control" style="width: auto" aria-label="Başlangıç">
        <input type="date" name="bitis" value="{{ $filters['bitis'] ?? '' }}" class="form-control" style="width: auto" aria-label="Bitiş">
        <button class="btn btn-outline-secondary">Süz</button>
    </form>
    @include('panel.stock.movements._table', ['movements' => $movements, 'showProduct' => true])
    <div class="mt-3">{{ $movements->links() }}</div>
@endsection
