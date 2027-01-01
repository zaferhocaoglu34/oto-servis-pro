@extends('layouts.panel')

@section('title', $report->title())

@section('content')
    @php
        $url = fn (array $extra) => route('panel.reports.show', ['report' => $report->key()] + array_filter($extra));
        $allows = fn (?string $p) => $p !== null && \App\Modules\Panel\Http\Middleware\RequirePermission::allows($currentEmployee, [$p]);
    @endphp
    <p class="small mb-2"><a href="{{ route('panel.reports.index') }}">← Raporlar</a></p>
    @if ($report->usesPeriod())
        <ul class="nav nav-pills small mb-2 gap-1" aria-label="Hazır dönemler">
            @foreach ($presets as $preset)
                @php($active = $preset['from'] === $filters->period->from->toDateString() && $preset['to'] === $filters->period->to->toDateString())
                <li class="nav-item"><a class="nav-link py-1 px-2 {{ $active ? 'active' : '' }}" href="{{ $url(['bas' => $preset['from'], 'bit' => $preset['to'], 'sube' => $branchId]) }}">{{ $preset['label'] }}</a></li>
            @endforeach
        </ul>
    @endif
    <div class="d-flex flex-wrap gap-2 align-items-end mb-3">
        @if ($report->usesPeriod() || $branches?->count() > 1)
            <form method="GET" action="{{ $url([]) }}" class="d-flex flex-wrap gap-2 align-items-end">
                @if ($report->usesPeriod())
                    <div><label class="form-label small mb-1" for="bas">Başlangıç</label><input type="date" id="bas" name="bas" value="{{ $filters->period->from->toDateString() }}" class="form-control form-control-sm" required></div>
                    <div><label class="form-label small mb-1" for="bit">Bitiş</label><input type="date" id="bit" name="bit" value="{{ $filters->period->to->toDateString() }}" class="form-control form-control-sm" required></div>
                @endif
                @if ($branches?->count() > 1)
                    <div><label class="form-label small mb-1" for="sube">Şube</label>
                        <select id="sube" name="sube" class="form-select form-select-sm">
                            <option value="">{{ $branchId === null ? $filters->branchLabel : 'Tümü' }}</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected($branchId === $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <button class="btn btn-sm btn-primary">Göster</button>
            </form>
        @endif
        <div class="d-flex gap-2 ms-lg-auto">
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('panel.reports.download', ['report' => $report->key(), 'format' => 'excel'] + $query) }}">Excel indir</a>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('panel.reports.download', ['report' => $report->key(), 'format' => 'pdf'] + $query) }}">PDF indir</a>
        </div>
    </div>
    <p class="small text-secondary">{{ $report->usesPeriod() ? $filters->period->label() : $filters->period->label().' itibarıyla' }} · {{ $filters->branchLabel }}</p>

    <div class="row g-3 mb-3">
        @foreach ($result->cards as $card)
            <div class="col-6 col-lg-4 col-xxl-2">
                <div class="card h-100"><div class="card-body p-3">
                    <div class="small text-secondary">{{ $card->label }}</div>
                    <div class="fs-5 fw-semibold osp-figure">{{ $card->type->format($card->value) }}</div>
                    @if ($card->hint)<div class="small text-secondary">{{ $card->hint }}</div>@endif
                </div></div>
            </div>
        @endforeach
    </div>
    @if ($result->notes !== [])
        <ul class="small text-secondary ps-3">@foreach ($result->notes as $note)<li>{{ $note }}</li>@endforeach</ul>
    @endif

    @foreach ($result->tables as $table)
        @php($linked = $allows($table->linkPermission))
        <section class="card mb-3">
            <div class="card-body pb-2">
                <h2 class="h6 mb-1">{{ $table->title }}</h2>
                @if ($table->note)<p class="small text-secondary mb-0">{{ $table->note }}</p>@endif
                @if ($table->chart !== null && count($table->rows) > 1)
                    @include('panel.reports._bars', ['bars' => \App\Modules\Reporting\Support\BarChart::fromTable($table)])
                @endif
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 small">
                    <thead><tr>
                        @foreach ($table->columns as $column)<th scope="col" class="{{ $column->type->isNumeric() ? 'text-end' : '' }} {{ $loop->first ? 'ps-3' : '' }} {{ $loop->last ? 'pe-3' : '' }}">{{ $column->label }}</th>@endforeach
                    </tr></thead>
                    <tbody>
                    @forelse (array_slice($table->rows, 0, $limit) as $row)
                        <tr>
                            @foreach ($table->columns as $column)
                                @php($text = $column->type->format($row[$column->key] ?? null))
                                <td class="{{ $column->type->isNumeric() ? 'text-end text-nowrap' : ($column->key === 'phone' ? 'text-nowrap' : '') }} {{ $loop->first ? 'ps-3' : '' }} {{ $loop->last ? 'pe-3' : '' }}">@if ($loop->first && $linked && isset($row['url']))<a href="{{ $row['url'] }}">{{ $text }}</a>@else{{ $text }}@endif</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($table->columns) }}" class="text-secondary text-center py-3">{{ $table->empty }}</td></tr>
                    @endforelse
                    </tbody>
                    @if ($table->total !== null && $table->rows !== [])
                        <tfoot><tr class="fw-semibold">
                            @foreach ($table->columns as $column)
                                <td class="{{ $column->type->isNumeric() ? 'text-end text-nowrap' : '' }} {{ $loop->first ? 'ps-3' : '' }} {{ $loop->last ? 'pe-3' : '' }}">{{ isset($table->total[$column->key]) ? $column->type->format($table->total[$column->key]) : '' }}</td>
                            @endforeach
                        </tr></tfoot>
                    @endif
                </table>
            </div>
            @if (count($table->rows) > $limit)
                <div class="card-body py-2 small text-secondary">{{ number_format(count($table->rows), 0, ',', '.') }} satırın ilk {{ $limit }} tanesi gösteriliyor; toplam bütün satırlarındır. Tamamı Excel dosyasındadır.</div>
            @endif
        </section>
    @endforeach
@endsection
