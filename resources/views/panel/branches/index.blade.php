@extends('layouts.panel')

@section('title', 'Şubeler')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="small text-secondary">Aktif şube: {{ $branches->where('is_active', true)->count() }}{{ $branchLimit !== null ? ' / '.$branchLimit : '' }}</span>
        <a href="{{ route('panel.branches.create') }}" class="btn btn-primary">Yeni şube</a>
    </div>
    <div class="card">
        <table class="table align-middle mb-0">
            <thead><tr><th>Kod</th><th>Şube</th><th>Personel</th><th>Durum</th><th></th></tr></thead>
            <tbody>
            @foreach ($branches as $branch)
                <tr>
                    <td>{{ $branch->code }}</td>
                    <td>{{ $branch->name }} @if ($branch->is_default)<span class="badge text-bg-light">Varsayılan</span>@endif<div class="small text-secondary">{{ collect([$branch->district, $branch->city])->filter()->join(' / ') }}</div></td>
                    <td>{{ $branch->employees_count }}</td>
                    <td>{!! $branch->is_active ? '<span class="badge text-bg-success">Aktif</span>' : '<span class="badge text-bg-secondary">Pasif</span>' !!}</td>
                    <td class="text-end"><a href="{{ route('panel.branches.edit', $branch) }}" class="btn btn-sm btn-outline-secondary">Düzenle</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
