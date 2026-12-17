@extends('layouts.auth')

@section('title', 'Kurtarma kodları')

@section('content')
    <div class="alert alert-warning small">Bu kodlar yalnızca şimdi gösteriliyor. Telefonunuza erişemezseniz giriş için kullanılır; her kod bir kez geçerlidir. Güvenli bir yere kaydedin.</div>
    <ul class="list-unstyled font-monospace row row-cols-2 g-2 mb-4">
        @foreach ($recoveryCodes as $code)
            <li class="col">{{ $code }}</li>
        @endforeach
    </ul>
    <a href="{{ route('admin.dashboard') }}" class="btn btn-primary w-100">Kodları kaydettim, panele geç</a>
@endsection
