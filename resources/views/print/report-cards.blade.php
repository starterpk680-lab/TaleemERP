@php($n = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'))
@php($ord = fn ($i) => $i ? $i.(in_array($i % 100, [11, 12, 13]) ? 'th' : (['th', 'st', 'nd', 'rd'][$i % 10] ?? 'th')) : '—')
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Report cards · {{ $exam->name }}</title>
    <style>
        @if (! $pdf) @page { size: A4; margin: 10mm; } @endif
        body { font-family: {!! $pdf ? 'dejavusans' : "'Inter', 'Segoe UI', system-ui, sans-serif" !!}; color: #0f172a; margin: 0; font-size: 9.5pt; }
        .actions { margin: 16px auto; text-align: center; }
        .actions button, .actions a { font: inherit; font-size: 13px; padding: 7px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; color: #0f172a; text-decoration: none; margin: 0 3px; display: inline-block; }
        .card { {{ $pdf ? '' : 'max-width: 190mm; margin: 0 auto 10mm;' }} border: 1.5px solid #334155; padding: 6mm; page-break-after: always; }
        .card:last-child { page-break-after: auto; }
        table { width: 100%; border-collapse: collapse; }
        h1 { font-size: 15pt; margin: 0; }
        .muted { color: #475569; }
        .small { font-size: 8pt; }
        .title { text-align: center; font-weight: bold; font-size: 11.5pt; letter-spacing: 1px; margin: 3mm 0; padding: 1.5mm; background: #e2e8f0; }
        .info td { padding: 1.2mm 1mm; }
        .info td.k { color: #475569; width: 17%; }
        .marks th, .marks td { border: 1px solid #94a3b8; padding: 1.6mm 2mm; }
        .marks th { background: #f1f5f9; font-size: 8.5pt; text-align: left; }
        .c { text-align: center; }
        .fail { color: #b91c1c; font-weight: bold; }
        .tot td { font-weight: bold; background: #f8fafc; }
        .sum td { border: 1px solid #94a3b8; padding: 2mm; text-align: center; width: 20%; }
        .sum .k { font-size: 7.5pt; color: #475569; }
        .sum .v { font-size: 12pt; font-weight: bold; margin: 0.5mm 0; }
        .box { border: 1px solid #94a3b8; padding: 2.5mm; margin-top: 3mm; min-height: 12mm; }
        .sign td { padding-top: 14mm; width: 33%; text-align: center; }
        .line { border-top: 1px solid #475569; margin: 0 6mm; padding-top: 1mm; font-size: 8pt; color: #475569; }
        .prov { color: #b45309; font-size: 8pt; text-align: center; margin-top: 2mm; }
        .scale td { font-size: 7.5pt; color: #475569; border: 1px solid #e2e8f0; text-align: center; padding: 1mm; }
        @media print { .actions { display: none; } .card { margin: 0; } }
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
    @foreach ($results as $r)
        @php($s = $r->student)
        @php($enr = $rolls->get($r->student_id))
        @php($att = $r->attendance ?? [])
        <div class="card">
            <table>
                <tr>
                    @if ($logo)<td style="width: 22mm"><img src="{{ $logo }}" alt="" style="width: 18mm; height: 18mm"></td>@endif
                    <td @if ($logo) style="text-align:left" @else style="text-align:center" @endif><h1>{{ $institution->name }}</h1><div class="muted small">{{ collect([$institution->address, $phone])->filter()->implode(' · ') }}</div></td>
                </tr>
            </table>
            <div class="title">REPORT CARD — {{ mb_strtoupper($exam->name) }}</div>
            <table class="info">
                <tr><td class="k">Student</td><td><b>{{ $s?->name }}</b></td><td class="k">Adm. no.</td><td>{{ $s?->admission_no }}</td></tr>
                <tr><td class="k">Father’s name</td><td>{{ $s?->father_name ?: '—' }}</td><td class="k">Class</td><td>{{ $classes[$r->class_id] ?? '' }}{{ $r->section_id && isset($sections[$r->section_id]) ? ' – '.$sections[$r->section_id] : '' }}</td></tr>
                <tr><td class="k">Session</td><td>{{ $exam->session?->name }}</td><td class="k">Roll no.</td><td>{{ $enr?->roll_no ?? '—' }}</td></tr>
            </table>
            <table class="marks" style="margin-top: 3mm">
                <thead><tr><th>Subject</th><th class="c" style="width:13%">Total</th><th class="c" style="width:13%">Pass marks</th><th class="c" style="width:14%">Obtained</th><th class="c" style="width:11%">Grade</th><th style="width:16%">Remarks</th></tr></thead>
                <tbody>
                @foreach ($r->subjects as $sub)
                    <tr>
                        <td>{{ $sub['subject'] }}</td>
                        <td class="c">{{ $n($sub['total']) }}</td>
                        <td class="c">{{ $n($sub['pass_marks'] ?? null) }}</td>
                        <td class="c {{ $sub['entered'] && ! $sub['pass'] ? 'fail' : '' }}">{{ $sub['absent'] ? 'Absent' : ($sub['entered'] ? $n($sub['obtained']) : '—') }}</td>
                        <td class="c">{{ $sub['grade'] }}</td>
                        <td class="small">{{ $sub['remark'] ?? '' }}</td>
                    </tr>
                @endforeach
                <tr class="tot"><td>Total</td><td class="c">{{ $n($r->total) }}</td><td></td><td class="c">{{ $n($r->obtained) }}</td><td class="c">{{ $r->grade }}</td><td></td></tr>
                </tbody>
            </table>
            <table class="sum" style="margin-top: 3mm">
                <tr>
                    <td><div class="k">Percentage</div><div class="v">{{ $n($r->percentage) }}%</div></td>
                    <td><div class="k">Grade</div><div class="v">{{ $r->grade }}</div></td>
                    <td><div class="k">Result</div><div class="v" @if ($r->result === 'fail') style="color:#b91c1c" @endif>{{ $r->result === 'incomplete' ? 'Incomplete' : ucfirst($r->result) }}</div></td>
                    <td><div class="k">Position in class</div><div class="v">{{ $ord($r->position_class) }}</div>@if ($r->position_class)<div class="k">of {{ $classSizes[$r->class_id] ?? '' }}</div>@endif</td>
                    <td><div class="k">Attendance</div><div class="v">{{ isset($att['percent']) && $att['percent'] !== null ? $n($att['percent']).'%' : '—' }}</div>@if (! empty($att['total']))<div class="k">{{ ($att['present'] ?? 0) + ($att['late'] ?? 0) }} of {{ $att['total'] }} days</div>@endif</td>
                </tr>
            </table>
            <div class="box"><b class="small muted">Remarks</b><br>{{ $r->remarks ?: '' }}</div>
            <table class="scale" style="margin-top: 3mm"><tr><td style="text-align:left;border:none">Grading:</td>@foreach ($grading['scale'] as $g)<td>{{ $g['grade'] }} {{ $g['min'] }}%+</td>@endforeach<td style="border:none">Pass {{ $grading['pass_percentage'] }}%</td></tr></table>
            <table class="sign"><tr><td><div class="line">Class teacher</div></td><td><div class="line">Principal</div></td><td><div class="line">Parent / guardian</div></td></tr></table>
            @unless ($exam->isPublished())<div class="prov">Provisional — results have not been published yet.</div>@endunless
        </div>
    @endforeach
</body>
</html>
