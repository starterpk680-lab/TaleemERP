<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Student ID cards · {{ $institution->name }}</title>
    <style>
        @page { size: A4 portrait; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: 'Inter', 'Segoe UI', system-ui, sans-serif; color: #0f172a; margin: 0; padding: 24px; font-size: 9pt; background: #f1f5f9; }
        .actions { margin-bottom: 16px; display: flex; gap: 8px; align-items: center; }
        .actions button { font: inherit; font-size: 13px; padding: 8px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; }
        .actions span { color: #475569; font-size: 12px; }
        .sheet { display: grid; grid-template-columns: repeat(2, 85.6mm); gap: 6mm 8mm; justify-content: center; }
        .card { width: 85.6mm; height: 54mm; border-radius: 3mm; overflow: hidden; background: #fff; border: 0.3mm solid #cbd5e1; display: flex; flex-direction: column; break-inside: avoid; page-break-inside: avoid; }
        .top { background: #0f766e; color: #fff; display: flex; align-items: center; gap: 2mm; padding: 2mm 3mm; height: 11mm; }
        .top img { width: 7mm; height: 7mm; object-fit: contain; background: #fff; border-radius: 1mm; }
        .top .n { font-weight: 700; font-size: 9pt; line-height: 1.1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .top .s { font-size: 6.5pt; opacity: .85; }
        .body { flex: 1; display: flex; gap: 3mm; padding: 2.5mm 3mm; }
        .photo { width: 20mm; height: 25mm; border-radius: 1.5mm; background: #e2e8f0; object-fit: cover; flex: none; display: flex; align-items: center; justify-content: center; color: #64748b; font-size: 14pt; font-weight: 700; }
        .info { min-width: 0; flex: 1; }
        .info .name { font-weight: 700; font-size: 10pt; line-height: 1.15; margin-bottom: 1mm; }
        .row { display: flex; font-size: 7pt; line-height: 1.45; }
        .row b { width: 15mm; flex: none; color: #475569; font-weight: 600; }
        .row span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .foot { font-size: 6pt; color: #64748b; padding: 0 3mm 1.5mm; display: flex; justify-content: space-between; }
        @media print { body { padding: 0; background: #fff; } .actions { display: none; } * { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
</head>
<body>
    <div class="actions">
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
        <button type="button" onclick="window.close()">Close</button>
        <span>{{ $cards->count() }} {{ \Illuminate\Support\Str::plural('card', $cards->count()) }} · standard card size (85.6 × 54 mm), 8 per A4 page. Turn on “Background graphics” in the print dialog.</span>
    </div>
    <div class="sheet">
        @foreach ($cards as $c)
            <div class="card">
                <div class="top">
                    @if ($institution->logoUrl())<img src="{{ $institution->logoUrl() }}" alt="">@endif
                    <div style="min-width:0">
                        <div class="n">{{ $institution->name }}</div>
                        <div class="s">Student identity card{{ $session ? ' · '.$session->name : '' }}</div>
                    </div>
                </div>
                <div class="body">
                    @if ($c['photo'])
                        <img class="photo" src="{{ $c['photo'] }}" alt="">
                    @else
                        <div class="photo">{{ mb_strtoupper(mb_substr($c['name'], 0, 1)) }}</div>
                    @endif
                    <div class="info">
                        <div class="name">{{ $c['name'] }}</div>
                        @if ($c['father'])<div class="row"><b>Parent</b><span>{{ $c['father'] }}</span></div>@endif
                        <div class="row"><b>Adm. no.</b><span>{{ $c['admission_no'] }}</span></div>
                        @if ($c['class'])<div class="row"><b>Class</b><span>{{ $c['class'] }}{{ $c['roll'] ? ' · Roll '.$c['roll'] : '' }}</span></div>@endif
                        @if ($c['dob'])<div class="row"><b>Born</b><span>{{ $c['dob'] }}</span></div>@endif
                        @if ($c['blood'])<div class="row"><b>Blood</b><span>{{ $c['blood'] }}</span></div>@endif
                        @if ($c['phone'])<div class="row"><b>Contact</b><span>{{ $c['phone'] }}</span></div>@endif
                    </div>
                </div>
                <div class="foot"><span>{{ \App\Core\Phone\PhoneNumber::display($institution->phone) ?? $institution->phone }}</span><span>If found, please return to the school.</span></div>
            </div>
        @endforeach
    </div>
</body>
</html>
