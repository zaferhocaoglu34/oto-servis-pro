@extends('layouts.public')

@section('title', 'Kurulum durumu')

@php
    $active = $tenant?->status === \App\Modules\Platform\Enums\TenantStatus::Active;
    $pending = $tenant !== null && ! $active && $tenant->status !== \App\Modules\Platform\Enums\TenantStatus::ProvisionFailed;
@endphp

@if ($pending)
    @push('head')
        <meta http-equiv="refresh" content="5">
    @endpush
@endif

@section('content')
    @error('code')<div class="alert alert-danger">{{ $message }}</div>@enderror

    @if ($active)
        <div class="alert alert-success mb-3">Paneliniz hazır.</div>
        <p><strong>{{ $registration->email }}</strong> adresine parola belirleme bağlantısı gönderdik. Bağlantı 48 saat geçerlidir.</p>
    @elseif ($pending)
        <div class="d-flex align-items-center gap-3">
            <div class="spinner-border text-primary" role="status" aria-hidden="true"></div>
            <div>{{ $registration->business_name }} için paneliniz hazırlanıyor. Bu sayfa kendini yeniler.</div>
        </div>
    @elseif ($tenant !== null)
        <div class="alert alert-warning mb-0">Kurulum sırasında bir sorun oluştu. Ekibimiz bilgilendirildi; kurulum tamamlanınca size e-posta göndereceğiz.</div>
    @else
        <div class="alert alert-secondary mb-0">Bu kayıt talebi sonuçlandı: {{ $registration->status->label() }}. <a href="{{ route('registration.create') }}">Yeniden kayıt olun</a>.</div>
    @endif
@endsection
