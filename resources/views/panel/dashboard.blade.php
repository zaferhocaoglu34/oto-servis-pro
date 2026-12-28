@extends('layouts.panel')

@section('title', 'Genel bakış')

@section('content')
    <div class="card mb-3">
        <div class="card-body">
            <h2 class="h5">Hoş geldiniz, {{ $currentEmployee->first_name }}.</h2>
            <p class="text-secondary mb-0">Müşteri, araç ve servis ekranları sonraki sürümlerde bu panele eklenecek.</p>
        </div>
    </div>
    @if (! empty($reconciliation['issues']))
        <div class="alert alert-danger" role="alert">
            <div class="fw-semibold">Mutabakat uyarısı</div>
            <p class="mb-1 small">{{ \Illuminate\Support\Carbon::parse($reconciliation['checked_at'])->timezone('Europe/Istanbul')->format('d.m.Y H:i') }} denetiminde kayıtlı bakiye ile hareketlerin toplamı arasında fark bulundu. Kayıtlar kendiliğinden düzeltilmedi; destek ekibine bildirin.</p>
            <ul class="mb-0 small">@foreach ($reconciliation['issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul>
        </div>
    @endif
    @if ($criticalCount !== null)
        <div class="row g-3 mb-3">
            <div class="col-sm-6 col-lg-3">
                <a href="{{ route('panel.stock.products.critical') }}" class="card text-decoration-none h-100">
                    <div class="card-body">
                        <div class="small text-secondary">Kritik stok</div>
                        <div class="fs-3 fw-semibold {{ $criticalCount > 0 ? 'text-danger' : '' }}" data-critical-count>{{ $criticalCount }}</div>
                        <div class="small text-secondary">kritik seviyenin altındaki ürün</div>
                    </div>
                </a>
            </div>
            @if ($negativeCount > 0)
                <div class="col-sm-6 col-lg-3">
                    <a href="{{ route('panel.stock.products.critical') }}" class="card text-decoration-none h-100 border-danger">
                        <div class="card-body">
                            <div class="small text-secondary">Eksi stok</div>
                            <div class="fs-3 fw-semibold text-danger">{{ $negativeCount }}</div>
                            <div class="small text-secondary">eksi bakiyeli ürün</div>
                        </div>
                    </a>
                </div>
            @endif
        </div>
    @endif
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
