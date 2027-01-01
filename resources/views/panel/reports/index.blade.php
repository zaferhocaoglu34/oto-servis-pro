@extends('layouts.panel')

@section('title', 'Raporlar')

@section('content')
    <div class="row g-3">
        @foreach ($reports as $report)
            <div class="col-sm-6 col-xl-4">
                <a href="{{ route('panel.reports.show', ['report' => $report->key()]) }}" class="card h-100 text-decoration-none">
                    <div class="card-body">
                        <h2 class="h6 text-primary">{{ $report->title() }}</h2>
                        <p class="small text-secondary mb-0">{{ $report->description() }}</p>
                    </div>
                </a>
            </div>
        @endforeach
    </div>
    @if ($reports === [])
        <p class="text-secondary">Açabileceğiniz bir rapor yok.</p>
    @endif
@endsection
