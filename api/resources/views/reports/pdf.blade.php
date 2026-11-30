<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }}</title>
    <style>
        @page { margin: 28px 28px 40px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1f2430; }
        h1 { font-size: 17px; margin: 0; }
        h2 { font-size: 11px; margin: 16px 0 6px; }
        .meta { color: #6b7280; margin-top: 3px; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        th { text-align: left; background: #eef0f6; border-bottom: 1px solid #c7cad6; padding: 5px; }
        td { border-bottom: 1px solid #e5e7eb; padding: 4px 5px; }
        tr { page-break-inside: avoid; }
        .num { text-align: right; }
        .summary { margin-top: 12px; }
        .summary td { width: 25%; border: 1px solid #e5e7eb; padding: 7px; vertical-align: top; }
        .summary span { display: block; color: #6b7280; }
        .summary strong { font-size: 12px; }
        .footer { position: fixed; bottom: -24px; left: 0; right: 0; text-align: center; color: #9ca3af; font-size: 8px; }
    </style>
</head>
<body>
@php
    $format = function ($value, string $type) {
        return match ($type) {
            'money' => number_format((float) $value, 2),
            'number' => number_format((float) $value, floor((float) $value) == (float) $value ? 0 : 2),
            'percent' => number_format((float) $value, 2).'%',
            default => (string) $value,
        };
    };
@endphp
<div class="footer">{{ $store['store_name'] }} &middot; Generated {{ now()->format('Y-m-d H:i') }}</div>

<h1>{{ $report['title'] }}</h1>
<div class="meta">
    {{ $store['store_name'] }} &middot;
    @if ($report['type'] === 'inventory-valuation') As of {{ now()->format('Y-m-d H:i') }}
    @else {{ $report['from'] }} to {{ $report['to'] }} @endif
    &middot; Amounts in {{ $store['currency_code'] }}
</div>

<table class="summary">
    @foreach (array_chunk($report['summary'], 4) as $chunk)
        <tr>
            @foreach ($chunk as $stat)
                <td><span>{{ $stat['label'] }}</span><strong>{{ $format($stat['value'], $stat['format']) }}</strong></td>
            @endforeach
            @for ($i = count($chunk); $i < 4; $i++) <td></td> @endfor
        </tr>
    @endforeach
</table>

@foreach ($report['tables'] as $table)
    <h2>{{ $table['title'] }}</h2>
    <table>
        <thead>
        <tr>
            @foreach ($table['columns'] as $column)
                <th class="{{ $column['format'] === 'text' ? '' : 'num' }}">{{ $column['label'] }}</th>
            @endforeach
        </tr>
        </thead>
        <tbody>
        @forelse ($table['rows'] as $row)
            <tr>
                @foreach ($table['columns'] as $column)
                    <td class="{{ $column['format'] === 'text' ? '' : 'num' }}">{{ $format($row[$column['key']] ?? '', $column['format']) }}</td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($table['columns']) }}">No data for this period.</td></tr>
        @endforelse
        </tbody>
    </table>
@endforeach
</body>
</html>
