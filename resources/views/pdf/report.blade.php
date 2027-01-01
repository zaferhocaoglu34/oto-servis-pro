<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <title>{{ $report->title() }}</title>
    <style>
        @page { margin: 12mm 10mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8px; color: #212529; }
        h1 { font-size: 15px; margin: 0 0 2px; }
        h2 { font-size: 10px; margin: 14px 0 3px; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; padding: 3px 4px; }
        .right { text-align: right; }
        .nowrap { white-space: nowrap; }
        .muted { color: #495057; }
        .head { border-bottom: 1px solid #212529; margin-bottom: 8px; }
        .cards td { border: 1px solid #dee2e6; padding: 5px 6px; }
        .cards .value { font-size: 11px; font-weight: bold; }
        .data th { border-bottom: 1px solid #212529; }
        .data td { border-bottom: 1px solid #dee2e6; }
        .data tr { page-break-inside: avoid; }
        .data .total td { border-top: 1px solid #212529; font-weight: bold; }
        p { margin: 2px 0; }
    </style>
</head>
<body>
<table class="head"><tr>
    <td><h1>{{ $report->title() }}</h1><div>{{ $report->usesPeriod() ? $filters->period->label() : $filters->period->label().' itibarıyla' }} · {{ $filters->branchLabel }}</div></td>
    <td class="right"><strong>{{ $business }}</strong><div class="muted">Alındığı zaman {{ $printedAt }}</div></td>
</tr></table>
<table class="cards"><tr>
    @foreach ($result->cards as $card)
        <td><div class="muted">{{ $card->label }}</div><div class="value">{{ $card->type->format($card->value) }}</div>@if ($card->hint)<div class="muted">{{ $card->hint }}</div>@endif</td>
    @endforeach
</tr></table>
@foreach ($result->notes as $note)<p class="muted">{{ $note }}</p>@endforeach
@foreach ($result->tables as $table)
    <h2>{{ $table->title }}</h2>
    @if ($table->note)<p class="muted">{{ $table->note }}</p>@endif
    @if ($table->rows === [])
        <p>{{ $table->empty }}</p>
    @else
        <table class="data">
            <thead><tr>@foreach ($table->columns as $column)<th class="{{ $column->type->isNumeric() ? 'right' : '' }}">{{ $column->label }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach ($table->rows as $row)
                <tr>@foreach ($table->columns as $column)<td class="{{ $column->type->isNumeric() ? 'right nowrap' : '' }}">{{ $column->type->format($row[$column->key] ?? null) }}</td>@endforeach</tr>
            @endforeach
            @if ($table->total !== null)
                <tr class="total">@foreach ($table->columns as $column)<td class="{{ $column->type->isNumeric() ? 'right nowrap' : '' }}">{{ isset($table->total[$column->key]) ? $column->type->format($table->total[$column->key]) : '' }}</td>@endforeach</tr>
            @endif
            </tbody>
        </table>
    @endif
@endforeach
</body>
</html>
