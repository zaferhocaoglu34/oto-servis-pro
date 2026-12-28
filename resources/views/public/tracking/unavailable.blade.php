@extends('layouts.tracking')
@section('branch', $contact['name'])
@section('content')
    <div class="card shadow-sm">
        <div class="card-body p-4">
            <h1 class="h4 mb-4">Bilgi için servisi arayın</h1>
            @include('public.tracking._contact')
        </div>
    </div>
@endsection
