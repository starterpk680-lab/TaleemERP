@php($fmt = function ($v, $type) {
    if ($v === null || $v === '') return '';
    return match ($type) {
        'money' => number_format((float) $v),
        'percent' => rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.').'%',
        'number' => is_numeric($v) ? rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.') : $v,
        'date' => \Carbon\Carbon::parse($v)->format('d M Y'),
        default => $v,
    };
})
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
    <style>
        @if (! $pdf) @page { size: A4 {{ count($r['columns']) > 6 ? 'landscape' : 'portrait' }}; margin: 10mm; } @endif
        body { font-family: {!! $pdf ? 'dejavusans' : "'Inter', 'Segoe UI', system-ui, sans-serif" !!}; color: #0f172a; margin: 0; font-size: 9pt; }
        .actions { margin: 16px auto; text-align: center; font-size: 13px; }
        .actions button { font: inherit; padding: 7px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; margin: 0 3px; }
        .wrap { {{ $pdf ? '' : 'max-width: 277mm; margin: 0 auto;' }} }
        h1 { font-size: 14pt; margin: 0; }
        .muted { color: #475569; font-size: 8.5pt; }
        table { width: 100%; border-collapse: collapse; margin-top: 4mm; }
        th, td { border: 1px solid #cbd5e1; padding: 1.5mm 2mm; text-align: left; }
        th { background: #f1f5f9; font-size: 8pt; }
        td.n, th.n { text-align: right; }
        tr.tot td { font-weight: bold; background: #f8fafc; }
        @media print { .actions { display: none; } }
    </style>
</head>
<body>
    @unless ($pdf)<div class="actions"><button type="button" onclick="window.print()">Print</button><button type="button" onclick="window.close()">Close</button></div>@endunless
    <div class="wrap">
        <h1>{{ $institution->name }} — {{ $title }}</h1>
        <div class="muted">
            @if (in_array('range', $filtersUsed, true)){{ \Carbon\Carbon::parse($f['from'])->format('d M Y') }} – {{ \Carbon\Carbon::parse($f['to'])->format('d M Y') }} · @endif
            @if (! empty($r['note'])){{ $r['note'] }} · @endif
            {{ count($r['rows']) }} rows · printed {{ now(config('taleem.timezone'))->format('d M Y, g:i A') }}
        </div>
        <table>
            <thead><tr>@foreach ($r['columns'] as $c)<th class="{{ in_array($c['type'], ['money', 'number', 'percent'], true) ? 'n' : '' }}">{{ $c['label'] }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse ($r['rows'] as $row)
                    <tr>@foreach ($r['columns'] as $c)<td class="{{ in_array($c['type'], ['money', 'number', 'percent'], true) ? 'n' : '' }}">{{ $fmt($row[$c['key']] ?? null, $c['type']) }}</td>@endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($r['columns']) ?: 1 }}">No data for these filters.</td></tr>
                @endforelse
                @if (! empty($r['totals']) && count($r['rows']))
                    <tr class="tot">@foreach ($r['columns'] as $c)<td class="{{ in_array($c['type'], ['money', 'number', 'percent'], true) ? 'n' : '' }}">{{ isset($r['totals'][$c['key']]) ? $fmt($r['totals'][$c['key']], $loop->first ? 'text' : $c['type']) : '' }}</td>@endforeach</tr>
                @endif
            </tbody>
        </table>
    </div>
</body>
</html>
