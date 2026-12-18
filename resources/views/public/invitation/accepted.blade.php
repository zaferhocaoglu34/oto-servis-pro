@extends('layouts.public')

@section('title', 'Parolanız belirlendi')

@section('content')
    <div class="alert alert-success mb-0">Parolanız kaydedildi. {{ $tenant->display_name }} paneline bu e-posta ve parolayla giriş yapabilirsiniz.</div>
@endsection
