@extends('layouts.panel')

@section('title', 'Genel bakış')

@section('content')
    <div class="card mb-3">
        <div class="card-body">
            <h2 class="h5">Hoş geldiniz, {{ $currentEmployee->first_name }}.</h2>
            <p class="text-secondary mb-0">Müşteri, araç ve servis ekranları sonraki sürümlerde bu panele eklenecek.</p>
        </div>
    </div>
    @if ($subscription)
        <div class="card">
            <div class="card-body small">
                <div class="fw-semibold">{{ $subscription->plan?->name }} paketi · {{ $subscription->status->label() }}</div>
                @if ($subscription->trial_ends_at && $subscription->status === \App\Modules\Platform\Enums\SubscriptionStatus::Trialing)
                    <div class="text-secondary">Deneme süreniz {{ $subscription->trial_ends_at->format('d.m.Y') }} tarihinde bitiyor ({{ max(0, (int) ceil(now()->floatDiffInDays($subscription->trial_ends_at, false))) }} gün kaldı).</div>
                @endif
            </div>
        </div>
    @endif
@endsection
