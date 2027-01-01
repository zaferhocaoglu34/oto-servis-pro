@extends('layouts.panel')

@section('title', 'Genel bakış')

@section('content')
    <div class="card mb-3">
        <div class="card-body">
            <h2 class="h5 mb-0">Hoş geldiniz, {{ $currentEmployee->first_name }}.</h2>
        </div>
    </div>
    @if (! empty($reconciliation['issues']))
        <div class="alert alert-danger" role="alert">
            <div class="fw-semibold">Mutabakat uyarısı</div>
            <p class="mb-1 small">{{ \Illuminate\Support\Carbon::parse($reconciliation['checked_at'])->timezone('Europe/Istanbul')->format('d.m.Y H:i') }} denetiminde kayıtlı bakiye ile hareketlerin toplamı arasında fark bulundu. Kayıtlar kendiliğinden düzeltilmedi; destek ekibine bildirin.</p>
            <ul class="mb-0 small">@foreach ($reconciliation['issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul>
        </div>
    @endif
    @if ($summary !== null)
        @php
            $V = \App\Modules\Reporting\Support\ValueType::class;
            [$services, $finance] = [$summary['services'], $summary['finance']];
        @endphp
        @if ($services !== null || $summary['assigned'] !== null || $summary['appointments'] !== null)
            <h2 class="h6 text-secondary">Bugün{{ $currentBranch ? ' · '.$currentBranch->name : '' }}</h2>
            <div class="row g-3 mb-3">
                @if ($summary['assigned'] !== null)
                    @include('panel.dashboard._card', ['label' => 'Size atanan açık servis', 'value' => $summary['assigned'], 'url' => route('panel.services.index')])
                @endif
                @if ($services !== null)
                    @include('panel.dashboard._card', ['label' => 'Açık servis', 'value' => $services['open'], 'url' => route('panel.services.index')])
                    @include('panel.dashboard._card', ['label' => 'Teslime hazır', 'value' => $services['ready'], 'url' => route('panel.services.index', ['gorunum' => 'tablo', 'durum' => 'ready'])])
                    @include('panel.dashboard._card', ['label' => 'Bugün söz verilen', 'value' => $services['promised'], 'url' => \App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, ['rapor.servis']) ? route('panel.reports.show', ['report' => 'servis']) : route('panel.services.index'),
                        'hint' => $services['overdue'] > 0 ? $services['overdue'].' servisin söz tarihi geçti' : 'Söz tarihi geçen servis yok', 'danger' => $services['overdue'] > 0])
                @endif
                @if ($summary['appointments'] !== null)
                    @include('panel.dashboard._card', ['label' => 'Bugünkü randevular', 'value' => $summary['appointments'], 'url' => route('panel.appointments.index', ['gorunum' => 'gun']), 'hint' => 'Henüz servise dönüşmemiş'])
                @endif
            </div>
        @endif
        @if ($finance !== null || $criticalCount !== null)
            <h2 class="h6 text-secondary">{{ $finance === null ? 'Stok' : ($criticalCount === null ? 'Para' : 'Para ve stok') }}</h2>
        @endif
    @endif
    <div class="row g-3 mb-3">
    @if ($summary !== null && $finance !== null)
            @php
                $today = now('Europe/Istanbul')->toDateString();
                $branchQuery = $currentBranch ? ['sube' => $currentBranch->id] : [];
            @endphp
                @include('panel.dashboard._card', ['label' => 'Bu ay ciro (KDV hariç)', 'value' => $V::Money->format($finance['revenue']), 'url' => route('panel.reports.show', ['report' => 'ciro'] + $branchQuery),
                    'hint' => $finance['change'] === null ? 'Geçen ayın aynı günlerinde ciro yok' : 'Geçen ayın aynı günlerine göre '.$V::Percent->format(ltrim($finance['change'], '-')).(str_starts_with($finance['change'], '-') ? ' az' : ' fazla')])
                @include('panel.dashboard._card', ['label' => 'Bugün tahsilat', 'value' => $V::Money->format($finance['collected']), 'url' => route('panel.reports.show', ['report' => 'kasa', 'bas' => $today, 'bit' => $today] + $branchQuery)])
                @include('panel.dashboard._card', ['label' => 'Müşteri alacağı (işletme geneli)', 'value' => $V::Money->format($finance['receivable']), 'url' => route('panel.reports.show', ['report' => 'alacak']),
                    'hint' => '90 günden eski: '.$V::Money->format($finance['receivable_old'])])
    @endif
    @if ($criticalCount !== null)
            <div class="col-6 col-lg-3">
                <a href="{{ route('panel.stock.products.critical') }}" class="card text-decoration-none h-100">
                    <div class="card-body">
                        <div class="small text-secondary">Kritik stok</div>
                        <div class="fs-3 fw-semibold {{ $criticalCount > 0 ? 'text-danger' : '' }}" data-critical-count>{{ $criticalCount }}</div>
                        <div class="small text-secondary">kritik seviyenin altındaki ürün</div>
                    </div>
                </a>
            </div>
            @if ($negativeCount > 0)
                <div class="col-6 col-lg-3">
                    <a href="{{ route('panel.stock.products.critical') }}" class="card text-decoration-none h-100 border-danger">
                        <div class="card-body">
                            <div class="small text-secondary">Eksi stok</div>
                            <div class="fs-3 fw-semibold text-danger">{{ $negativeCount }}</div>
                            <div class="small text-secondary">eksi bakiyeli ürün</div>
                        </div>
                    </a>
                </div>
            @endif
    @endif
    </div>
    @if ($summary !== null && ($summary['trend'] !== null || $summary['statuses'] !== null))
        <div class="row g-3 mb-3">
            @if ($summary['trend'] !== null)
                <div class="col-lg-6"><div class="card h-100"><div class="card-body">
                    <h2 class="h6">Son 6 ayın cirosu</h2>
                    @include('panel.reports._bars', ['bars' => $summary['trend']])
                </div></div></div>
            @endif
            @if ($summary['statuses'] !== null)
                @php($most = max(1, ...array_column($summary['statuses'], 'total')))
                <div class="col-lg-6"><div class="card h-100"><div class="card-body">
                    <h2 class="h6">Açık servisler, duruma göre</h2>
                    @foreach ($summary['statuses'] as $row)
                        <a href="{{ route('panel.services.index', ['gorunum' => 'tablo', 'durum' => $row['status']->value]) }}" class="d-block text-decoration-none text-body small mb-2">
                            <span class="d-flex justify-content-between"><span>{{ $row['status']->label() }}</span><span class="fw-semibold">{{ $row['total'] }}</span></span>
                            <span class="osp-meter d-block"><span style="width: {{ intdiv($row['total'] * 100, $most) }}%"></span></span>
                        </a>
                    @endforeach
                </div></div></div>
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
