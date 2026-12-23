@extends('layouts.panel')

@section('title', 'Tedarikçiler')

@section('content')
    @include('panel.stock._nav')
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-end mb-3">
        <form method="GET" action="{{ route('panel.stock.suppliers.index') }}" class="d-flex gap-2" role="search">
            <input type="search" name="q" value="{{ $q }}" class="form-control" style="min-width: 260px" placeholder="Ünvan, tedarikçi no veya vergi no" aria-label="Tedarikçi ara">
            <button class="btn btn-outline-secondary">Ara</button>
        </form>
        @unless ($panelRestricted)<a href="{{ route('panel.stock.suppliers.create') }}" class="btn btn-primary">Yeni tedarikçi</a>@endunless
    </div>
    @error('form')<div class="alert alert-danger">{{ $message }}</div>@enderror
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>No</th><th>Ünvan</th><th>Telefon</th><th>Yetkili</th><th class="text-end">Alış faturası</th><th></th></tr></thead>
                <tbody>
                @forelse ($suppliers as $supplier)
                    <tr>
                        <td class="small text-nowrap">{{ $supplier->supplier_no }}</td>
                        <td>{{ $supplier->company_name }}</td>
                        <td>{{ $supplier->phone ?? '—' }}</td>
                        <td>{{ $supplier->contact_person ?? '—' }}</td>
                        <td class="text-end">{{ $supplier->purchases_count }}</td>
                        <td class="text-end text-nowrap">
                            @unless ($panelRestricted)
                                <a href="{{ route('panel.stock.suppliers.edit', $supplier) }}" class="btn btn-sm btn-link p-0">Düzenle</a>
                                @if ($supplier->purchases_count === 0)
                                    <form method="POST" action="{{ route('panel.stock.suppliers.destroy', $supplier) }}" class="d-inline">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0 ms-2">Sil</button></form>
                                @endif
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-secondary text-center py-4">Henüz tedarikçi yok.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $suppliers->links() }}</div>
@endsection
