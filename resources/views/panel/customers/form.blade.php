@extends('layouts.panel')

@section('title', $customer ? $customer->display_name : 'Yeni müşteri')

@section('content')
    <form method="POST" action="{{ $customer ? route('panel.customers.update', $customer) : route('panel.customers.store') }}" class="card" style="max-width: 860px" novalidate data-customer-form>
        @csrf
        @if ($customer) @method('PUT') @endif
        <div class="card-body row g-3">
            @include('panel.customers._fields', ['p' => '', 'customer' => $customer, 'compact' => false])
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ $customer ? route('panel.customers.show', $customer) : route('panel.customers.index') }}" class="btn btn-outline-secondary">Vazgeç</a>
            <button type="submit" class="btn btn-primary">Kaydet</button>
        </div>
    </form>
@endsection
