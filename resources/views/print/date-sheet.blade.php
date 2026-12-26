@php($fmtTime = fn ($t) => $t ? \Carbon\Carbon::createFromFormat('H:i:s', strlen($t) === 5 ? $t.':00' : $t)->format('g:i A') : '')
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Date sheet · {{ $exam->name }}</title>
    <style>
        @if (! $pdf) @page { size: A4; margin: 12mm; } @endif
        body { font-family: {!! $pdf ? 'dejavusans' : "'Inter', 'Segoe UI', system-ui, sans-serif" !!}; color: #0f172a; margin: 0; font-size: 10pt; }
        .actions { margin: 16px auto; text-align: center; }
        .actions button, .actions a { font: inherit; font-size: 13px; padding: 7px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; color: #0f172a; text-decoration: none; margin: 0 3px; display: inline-block; }
        .sheet { {{ $pdf ? '' : 'max-width: 186mm; margin: 0 auto 10mm;' }} page-break-after: always; }
        .sheet:last-child { page-break-after: auto; }
        .head { text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 3mm; margin-bottom: 4mm; }
        h1 { font-size: 15pt; margin: 0; }
        h2 { font-size: 12pt; margin: 2mm 0 0; }
        .muted { color: #475569; }
        .small { font-size: 8.5pt; }
        table.ds { width: 100%; border-collapse: collapse; margin-top: 3mm; }
        table.ds th, table.ds td { border: 1px solid #64748b; padding: 2.2mm 2mm; text-align: left; }
        table.ds th { background: #e2e8f0; font-size: 9pt; }
        .instr { margin-top: 5mm; font-size: 9pt; white-space: pre-line; }
        .sign { margin-top: 16mm; text-align: right; font-size: 9pt; }
        @media print { .actions { display: none; } .sheet { margin: 0; } }
    </style>
</head>
<body>
    @unless ($pdf)
        <div class="actions">
            <button type="button" onclick="window.print()">Print</button>
            <a href="{{ request()->fullUrlWithQuery(['pdf' => 1]) }}">PDF</a>
            <button type="button" onclick="window.close()">Close</button>
        </div>
    @endunless
    @foreach ($byClass as $classId => $papers)
        <div class="sheet">
            <div class="head">
                <h1>{{ $institution->name }}</h1>
                @if ($institution->address || $phone)<div class="muted small">{{ collect([$institution->address, $phone])->filter()->implode(' · ') }}</div>@endif
                <h2>Date sheet — {{ $exam->name }}</h2>
                <div class="small">Class: <b>{{ $papers->first()->schoolClass?->name }}</b> · Session {{ $exam->session?->name }}</div>
            </div>
            <table class="ds">
                <thead><tr><th style="width:24%">Date</th><th style="width:14%">Day</th><th>Subject</th><th style="width:20%">Time</th><th style="width:10%">Marks</th>@if ($papers->whereNotNull('room')->isNotEmpty())<th style="width:10%">Room</th>@endif</tr></thead>
                <tbody>
                @foreach ($papers as $p)
                    <tr>
                        <td>{{ $p->date ? $p->date->format('d M Y') : 'To be announced' }}</td>
                        <td>{{ $p->date?->format('l') }}</td>
                        <td><b>{{ $p->subject?->name }}</b></td>
                        <td>{{ trim($fmtTime($p->start_time).($p->end_time ? ' – '.$fmtTime($p->end_time) : '')) }}</td>
                        <td>{{ rtrim(rtrim(number_format($p->total_marks, 2, '.', ''), '0'), '.') }}</td>
                        @if ($papers->whereNotNull('room')->isNotEmpty())<td>{{ $p->room }}</td>@endif
                    </tr>
                @endforeach
                </tbody>
            </table>
            @if ($exam->instructions)<div class="instr"><b>Instructions</b><br>{{ $exam->instructions }}</div>@endif
            <div class="sign">______________________<br>Principal</div>
        </div>
    @endforeach
</body>
</html>
