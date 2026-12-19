@extends('layouts.panel')

@section('title', 'Roller')

@section('content')
    <div class="d-flex justify-content-end mb-3">
        <a href="{{ route('panel.roles.create') }}" class="btn btn-primary">Yeni rol</a>
    </div>
    <div class="card">
        <table class="table align-middle mb-0">
            <thead><tr><th>Rol</th><th>İzin</th><th>Personel</th><th></th></tr></thead>
            <tbody>
            @foreach ($roles as $role)
                <tr>
                    <td>{{ $role->label }} @if ($role->is_system)<span class="badge text-bg-light">Hazır</span>@endif</td>
                    <td>{{ $role->permissions_count }}</td>
                    <td>{{ $employeeCounts[$role->id] ?? 0 }}</td>
                    <td class="text-end"><a href="{{ route('panel.roles.edit', $role) }}" class="btn btn-sm btn-outline-secondary">{{ $role->is_system ? 'İncele' : 'Düzenle' }}</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
