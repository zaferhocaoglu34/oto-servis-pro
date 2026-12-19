@extends('layouts.public')

@section('title', 'Davet kabul edildi')

@section('content')
    <div class="alert alert-success">{{ ($existingAccount ?? false) ? 'Davetiniz kabul edildi.' : 'Parolanız kaydedildi.' }} {{ $tenant->display_name }} paneline bu e-posta ve parolayla giriş yapabilirsiniz.</div>
    <a href="{{ route('panel.login') }}" class="btn btn-primary w-100">Girişe git</a>
@endsection
