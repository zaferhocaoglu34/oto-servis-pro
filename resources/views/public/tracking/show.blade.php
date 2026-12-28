@extends('layouts.tracking')
@php($M = \App\Modules\Core\Support\Money::class)
@section('branch', $page['contact']['name'])
@section('content')
    <div class="card shadow-sm mb-3">
        <div class="card-body p-4">
            <div class="osp-plate">{{ $page['plate'] }}</div>
            <div class="text-secondary mt-2">{{ implode(' · ', array_filter([$page['vehicle'], 'Takip no '.$page['tracking_no']])) }}</div>

            <h1 class="h3 mt-4 mb-1">{{ $page['headline'] }}</h1>
            @if ($page['note'])<p class="mb-0">{{ $page['note'] }}</p>@endif

            @if ($page['step'] !== null)
                <ol class="osp-steps" aria-label="Servis adımları">
                    @foreach ($steps as $index => $step)
                        <li class="{{ $index < $page['step'] ? 'is-done' : ($index === $page['step'] ? 'is-current' : '') }}" @if ($index === $page['step']) aria-current="step" @endif>{{ $step }}</li>
                    @endforeach
                </ol>
            @endif

            @if ($page['approval'])
                <div class="alert alert-warning mt-4 mb-0">
                    <div class="fw-semibold">Onayınızı bekleyen iş</div>
                    <div class="osp-pre-line">{{ $page['approval']['description'] }}</div>
                    @if ($page['approval']['amount'])<div class="mt-1">Tutar: <strong>{{ $M::format($page['approval']['amount']) }}</strong></div>@endif
                    <div class="mt-2">Onaylamak veya vazgeçmek için servisi arayın.</div>
                </div>
            @endif
        </div>
    </div>

    @if ($page['lines'] || $page['amount'])
        <div class="card shadow-sm mb-3">
            <div class="card-body p-4">
                @if ($page['lines'])
                    <h2 class="h5">{{ $page['finished'] ? 'Yapılan işler' : 'Onaylanan işler' }}</h2>
                    <ul class="list-unstyled mb-0">
                        @foreach ($page['lines'] as $line)
                            <li class="d-flex justify-content-between gap-3 py-1"><span class="text-break">{{ $line['description'] }}</span><span class="text-secondary text-nowrap">{{ $line['quantity'] }}</span></li>
                        @endforeach
                    </ul>
                @endif
                @if ($page['amount'])
                    <div class="{{ $page['lines'] ? 'border-top mt-3 pt-3' : '' }}">
                        @switch($page['amount']['state'])
                            @case('updating')
                                <div>Tutar güncelleniyor</div>
                                @break
                            @case('preparing')
                                <div>Tutar hazırlanıyor</div>
                                @break
                            @default
                                @if ($page['amount']['discount'] ?? null)
                                    <div class="d-flex justify-content-between"><span>İndirim</span><span>{{ $M::format($page['amount']['discount']) }}</span></div>
                                @endif
                                <div class="d-flex justify-content-between fs-5"><span>Toplam <span class="small text-secondary">(KDV dahil)</span></span><strong>{{ $M::format($page['amount']['total']) }}</strong></div>
                                @if ($page['amount']['paid'] ?? null)
                                    <div class="d-flex justify-content-between"><span>Bu servise alınan ödeme</span><span>{{ $M::format($page['amount']['paid']) }}</span></div>
                                @endif
                                @if ($page['amount']['state'] === 'estimate')<div class="small text-secondary mt-1">Kesin tutar kapanışta belli olur.</div>@endif
                        @endswitch
                    </div>
                @endif
            </div>
        </div>
    @endif

    @if ($page['receipt'])
        <a href="{{ route('tracking.receipt', ['token' => $token]) }}" class="btn btn-lg btn-primary w-100 mb-2">Servis fişini indir (PDF)</a>
    @endif
    @include('public.tracking._contact', ['contact' => $page['contact']])
@endsection
