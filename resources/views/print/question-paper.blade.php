@php($n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'))
@php($ur = fn ($t) => nl2br(e($t)))
@php($letters = ['a', 'b', 'c', 'd', 'e', 'f'])
@php($urFirst = (bool) ($h['urdu_first'] ?? false))
@php($qn = 0)
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $paper->title }}</title>
    <style>
        @unless ($pdf)
        @font-face { font-family: 'Noto Nastaliq Urdu'; src: url('{{ asset('fonts/noto-nastaliq-urdu.woff2') }}') format('woff2'); font-display: block; }
        @page { size: A4; margin: 12mm 14mm; }
        @endunless
        body { font-family: {!! $pdf ? 'dejavusans' : "'Inter', 'Segoe UI', system-ui, sans-serif" !!}; color: #0f172a; margin: 0; font-size: 10.5pt; line-height: 1.45; }
        .ur { font-family: {!! $pdf ? 'xbriyaz' : "'Noto Nastaliq Urdu', serif" !!}; direction: rtl; text-align: right; font-size: {{ $pdf ? '12pt' : '11.5pt' }}; line-height: {{ $pdf ? '1.7' : '2.3' }}; }
        .actions { margin: 16px auto; text-align: center; font-size: 13px; }
        .actions button, .actions a { font: inherit; padding: 7px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; color: #0f172a; text-decoration: none; margin: 0 3px; display: inline-block; }
        .actions .note { color: #64748b; font-size: 12px; margin-top: 6px; }
        .page { {{ $pdf ? '' : 'max-width: 182mm; margin: 0 auto;' }} }
        table { border-collapse: collapse; }
        .head { width: 100%; border-bottom: 2px solid #0f172a; }
        h1 { font-size: 15pt; margin: 0; }
        h2 { font-size: 12pt; margin: 1mm 0 0; }
        .meta { width: 100%; margin-top: 2mm; font-size: 9.5pt; }
        .meta td { padding: 1mm 0; }
        .student { width: 100%; margin-top: 2mm; font-size: 9.5pt; }
        .student td { padding: 2mm 0 0; }
        .blank { border-bottom: 1px solid #334155; display: inline-block; width: 55mm; }
        .instr { margin-top: 3mm; border: 1px solid #cbd5e1; padding: 2mm 3mm; font-size: 9.5pt; }
        .section { margin-top: 5mm; }
        .stitle { width: 100%; background: #f1f5f9; border-top: 1px solid #94a3b8; border-bottom: 1px solid #94a3b8; }
        .stitle td { padding: 1.5mm 2mm; font-weight: bold; }
        .sinstr { font-size: 9.5pt; font-style: italic; margin: 1.5mm 0; }
        .q { width: 100%; margin-top: 2.5mm; page-break-inside: avoid; }
        .q td { vertical-align: top; }
        .qn { width: 9mm; font-weight: bold; }
        .qm { width: 12mm; text-align: right; font-weight: bold; font-size: 9.5pt; white-space: nowrap; }
        .opts { width: 100%; margin-top: 1mm; }
        .opts td { width: 50%; padding: 0.8mm 0; vertical-align: top; }
        .match { margin-top: 1.5mm; width: 92%; }
        .match td, .match th { border: 1px solid #94a3b8; padding: 1.2mm 2mm; font-size: 9.5pt; }
        .match th { background: #f8fafc; }
        .lines div { border-bottom: 1px dotted #94a3b8; height: 7.5mm; }
        img.qimg { max-width: 110mm; max-height: 70mm; margin-top: 1.5mm; }
        .end { text-align: center; margin-top: 8mm; font-size: 9pt; color: #475569; }
        @media print { .actions { display: none; } }
    </style>
</head>
<body>
    @unless ($pdf)
        <div class="actions">
            <button type="button" onclick="window.print()">Print / Save as PDF</button>
            <a href="{{ request()->fullUrlWithQuery(['pdf' => 1]) }}">Quick PDF</a>
            <button type="button" onclick="window.close()">Close</button>
            <div class="note">For Urdu in Nastaliq script, use “Print / Save as PDF”. The quick PDF shows Urdu in Naskh script.</div>
        </div>
    @endunless
    <div class="page">
        <table class="head">
            <tr>
                @if ($logo)<td style="width: 20mm; padding-bottom: 2mm"><img src="{{ $logo }}" alt="" style="width: 16mm; height: 16mm"></td>@endif
                <td style="text-align: center; padding-bottom: 2mm">
                    <h1>{{ $institution->name }}</h1>
                    @if (! empty($h['exam_title']))<h2>{{ $h['exam_title'] }}</h2>@endif
                </td>
                @if ($logo)<td style="width: 20mm"></td>@endif
            </tr>
        </table>
        <table class="meta">
            <tr>
                <td>Class: <b>{{ $paper->schoolClass?->name ?? '—' }}</b></td>
                <td>Subject: <b>{{ $paper->subject?->name ?? '—' }}</b></td>
                <td style="text-align:right">Total marks: <b>{{ $n($paper->total_marks) }}</b></td>
            </tr>
            <tr>
                <td>@if (! empty($h['date']))Date: {{ $h['date'] }}@endif</td>
                <td></td>
                <td style="text-align:right">@if (! empty($h['time_allowed']))Time allowed: <b>{{ $h['time_allowed'] }}</b>@endif</td>
            </tr>
        </table>
        @if ($h['show_student_fields'] ?? true)
            <table class="student"><tr><td>Name: <span class="blank"></span></td><td>Roll no.: <span class="blank" style="width: 25mm"></span></td><td style="text-align:right">Section: <span class="blank" style="width: 20mm"></span></td></tr></table>
        @endif
        @if (! empty($h['instructions']) || ! empty($h['instructions_ur']))
            <div class="instr">
                @if ($urFirst && ! empty($h['instructions_ur']))<div class="ur" lang="ur" dir="rtl">{!! $ur($h['instructions_ur']) !!}</div>@endif
                @if (! empty($h['instructions']))<div><b>Instructions:</b> {!! $h['instructions'] !!}</div>@endif
                @if (! $urFirst && ! empty($h['instructions_ur']))<div class="ur" lang="ur" dir="rtl">{!! $ur($h['instructions_ur']) !!}</div>@endif
            </div>
        @endif

        @foreach ($sections as $sec)
            @php($secMarks = collect($sec['questions'] ?? [])->sum('marks'))
            <div class="section">
                @if (($sec['title'] ?? '') !== '' || ($sec['title_ur'] ?? '') !== '')
                    <table class="stitle"><tr>
                        <td>{{ $sec['title'] ?? '' }}@if ($secMarks) <span style="font-weight:normal">({{ $n($secMarks) }} marks)</span>@endif</td>
                        @if (($sec['title_ur'] ?? '') !== '')<td class="ur" lang="ur" dir="rtl">{{ $sec['title_ur'] }}</td>@endif
                    </tr></table>
                @endif
                @if (($sec['attempt'] ?? '') !== '')<div class="sinstr"><b>{{ $sec['attempt'] }}</b></div>@endif
                @if (($sec['instructions'] ?? '') !== '')<div class="sinstr">{!! $sec['instructions'] !!}</div>@endif
                @if (($sec['instructions_ur'] ?? '') !== '')<div class="ur" lang="ur" dir="rtl">{!! $ur($sec['instructions_ur']) !!}</div>@endif

                @foreach ($sec['questions'] ?? [] as $q)
                    @php($qn++)
                    <table class="q"><tr>
                        <td class="qn">{{ $qn }}.</td>
                        <td>
                            @if ($urFirst && ($q['text_ur'] ?? '') !== '')<div class="ur" lang="ur" dir="rtl">{!! $ur($q['text_ur']) !!}</div>@endif
                            @if (($q['text'] ?? '') !== '')<div>{!! $q['text'] !!}</div>@endif
                            @if (! $urFirst && ($q['text_ur'] ?? '') !== '')<div class="ur" lang="ur" dir="rtl">{!! $ur($q['text_ur']) !!}</div>@endif
                            @if (! empty($q['image']) && ($src = $img($q['image'])))<div><img class="qimg" src="{{ $src }}" alt=""></div>@endif

                            @if (! empty($q['options']))
                                <table class="opts">
                                    @foreach (array_chunk($q['options'], 2) as $ri => $row)
                                        <tr>
                                            @foreach ($row as $ci => $o)
                                                <td>({{ $letters[$ri * 2 + $ci] ?? '' }}) {{ $o['text'] ?? '' }}@if (($o['text_ur'] ?? '') !== '') <span class="ur" lang="ur" dir="rtl">{{ $o['text_ur'] }}</span>@endif</td>
                                            @endforeach
                                            @if (count($row) === 1)<td></td>@endif
                                        </tr>
                                    @endforeach
                                </table>
                            @endif

                            @if (! empty($q['pairs']))
                                <table class="match">
                                    <tr><th style="width:50%">Column A</th><th>Column B</th></tr>
                                    @foreach ($q['pairs'] as $i => $p)
                                        <tr>
                                            <td>{{ $i + 1 }}. {{ $p['left'] ?? '' }}@if (($p['left_ur'] ?? '') !== '') <span class="ur" lang="ur" dir="rtl">{{ $p['left_ur'] }}</span>@endif</td>
                                            <td>{{ $letters[$i] ?? chr(97 + $i) }}. {{ $p['right'] ?? '' }}@if (($p['right_ur'] ?? '') !== '') <span class="ur" lang="ur" dir="rtl">{{ $p['right_ur'] }}</span>@endif</td>
                                        </tr>
                                    @endforeach
                                </table>
                            @endif

                            @if (($h['show_answer_lines'] ?? true) && ($q['lines'] ?? 0) > 0)
                                <div class="lines">@for ($i = 0; $i < $q['lines']; $i++)<div></div>@endfor</div>
                            @endif
                        </td>
                        <td class="qm">@if ($q['marks'])[{{ $n($q['marks']) }}]@endif</td>
                    </tr></table>
                @endforeach
            </div>
        @endforeach
        <div class="end">— End of paper —</div>
    </div>
</body>
</html>
