<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · {{ $subtitle }}</title>
    <style>
        @page { size: A4 landscape; margin: 8mm; }
        * { box-sizing: border-box; }
        body { font-family: 'Inter', 'Segoe UI', system-ui, sans-serif; color: #0f172a; margin: 0; padding: 20px; font-size: 8pt; }
        .actions { margin-bottom: 14px; display: flex; gap: 8px; align-items: center; }
        .actions button { font: inherit; font-size: 13px; padding: 7px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; }
        .actions span { color: #475569; font-size: 12px; }
        header { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 8px; }
        h1 { font-size: 13pt; margin: 0; }
        .sub { color: #475569; font-size: 9pt; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 0.25mm solid #94a3b8; padding: 1.2mm 0.5mm; text-align: center; overflow: hidden; white-space: nowrap; }
        th { background: #f1f5f9; font-weight: 600; font-size: 7pt; }
        td.name, th.name { text-align: left; padding-left: 1.5mm; width: 42mm; text-overflow: ellipsis; }
        th.no, td.no { width: 9mm; }
        th.t, td.t { width: 7mm; background: #f8fafc; font-weight: 600; }
        th.pct, td.pct { width: 10mm; font-weight: 700; }
        .off { background: #e2e8f0; color: #94a3b8; }
        .A { color: #b91c1c; font-weight: 700; }
        .L { color: #b45309; font-weight: 600; }
        .Lv, .H { color: #1d4ed8; }
        .dow { display: block; font-weight: 400; font-size: 5.5pt; color: #64748b; }
        .low { color: #b91c1c; }
        tr.left td.name { color: #94a3b8; text-decoration: line-through; }
        footer { margin-top: 6px; display: flex; justify-content: space-between; color: #475569; font-size: 7pt; }
        .sign { margin-top: 18px; display: flex; justify-content: flex-end; gap: 40mm; font-size: 8pt; }
        .sign span { border-top: 0.3mm solid #475569; padding-top: 1mm; min-width: 40mm; text-align: center; }
        tr { break-inside: avoid; }
        thead { display: table-header-group; }
        @media print { body { padding: 0; } .actions { display: none; } * { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
</head>
<body>
    <div class="actions">
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
        <button type="button" onclick="window.close()">Close</button>
        <span>A4 landscape. Turn on “Background graphics” in the print dialog.</span>
    </div>
    <header>
        <div>
            <h1>{{ $institution->name }}</h1>
            <div class="sub">{{ $title }} · {{ $subtitle }}</div>
        </div>
        <div class="sub">{{ $data['daysTaken'] }} {{ \Illuminate\Support\Str::plural('day', $data['daysTaken']) }} marked</div>
    </header>
    @php($isStaff = array_key_exists('half_day', $data['rows'][0] ?? []))
    <table>
        <thead>
            <tr>
                <th class="no">{{ $isStaff ? 'No.' : 'Roll' }}</th>
                <th class="name">Name</th>
                @foreach ($data['days'] as $d)
                    <th class="{{ $d['working'] ? '' : 'off' }}">{{ $d['day'] }}<span class="dow">{{ substr($d['dow'], 0, 2) }}</span></th>
                @endforeach
                <th class="t">P</th><th class="t">A</th><th class="t">L</th>
                @if ($isStaff)<th class="t">H</th>@endif
                <th class="t">Lv</th><th class="pct">%</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($data['rows'] as $r)
                <tr class="{{ ($r['left'] ?? false) ? 'left' : '' }}">
                    <td class="no">{{ $isStaff ? $r['admission_no'] : ($r['roll_no'] ?? '') }}</td>
                    <td class="name">{{ $r['name'] }}</td>
                    @foreach ($data['days'] as $d)
                        @php($m = $r['marks'][$d['date']] ?? null)
                        <td class="{{ $d['working'] ? '' : 'off' }} {{ $m ? $short[$m] : '' }}">{{ $m ? $short[$m] : '' }}</td>
                    @endforeach
                    <td class="t">{{ $r['present'] }}</td><td class="t">{{ $r['absent'] }}</td><td class="t">{{ $r['late'] }}</td>
                    @if ($isStaff)<td class="t">{{ $r['half_day'] }}</td>@endif
                    <td class="t">{{ $r['leave'] }}</td>
                    <td class="pct {{ $r['percent'] !== null && $r['percent'] < 75 ? 'low' : '' }}">{{ $r['percent'] !== null ? rtrim(rtrim(number_format($r['percent'], 1), '0'), '.') : '–' }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ count($data['days']) + 8 }}">No records.</td></tr>
            @endforelse
        </tbody>
    </table>
    <footer>
        <span>P present · A absent · L late{{ $isStaff ? ' · H half day' : '' }} · Lv leave. Grey columns are non-working days. % = (present + late{{ $isStaff ? ' + ½ half day' : '' }}) ÷ days marked.</span>
        <span>Printed {{ now()->format('d M Y') }}</span>
    </footer>
    <div class="sign"><span>Class teacher</span><span>Principal</span></div>
</body>
</html>
