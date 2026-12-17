@php($n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'))
@php($letters = ['a', 'b', 'c', 'd', 'e', 'f'])
@php($qn = 0)
@php($all = collect($sections)->flatMap(fn ($s) => $s['questions'] ?? []))
@php($hasAnswer = fn ($q) => in_array($q['type'] ?? '', ['mcq', 'true_false'], true) ? isset($q['answer_index']) && $q['answer_index'] !== null : trim((string) ($q['answer'] ?? '')) !== '')
@php($missing = $all->reject($hasAnswer)->count())
@php($objective = $all->filter(fn ($q) => in_array($q['type'] ?? '', ['mcq', 'true_false'], true))->count())
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Answer key — {{ $paper->title }}</title>
    <style>
        @unless ($pdf)
        @font-face { font-family: 'Noto Nastaliq Urdu'; src: url('{{ asset('fonts/noto-nastaliq-urdu.woff2') }}') format('woff2'); font-display: block; }
        @page { size: A4; margin: 12mm 14mm; }
        @endunless
        body { font-family: {!! $pdf ? 'dejavusans' : "'Inter', 'Segoe UI', system-ui, sans-serif" !!}; color: #0f172a; margin: 0; font-size: 10pt; line-height: 1.45; }
        .ur { font-family: {!! $pdf ? 'xbriyaz' : "'Noto Nastaliq Urdu', serif" !!}; direction: rtl; font-size: 11pt; }
        .actions { margin: 16px auto; text-align: center; font-size: 13px; }
        .actions button, .actions a { font: inherit; padding: 7px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; color: #0f172a; text-decoration: none; margin: 0 3px; display: inline-block; }
        .warn { max-width: 182mm; margin: 0 auto 10px; background: #fffbeb; border: 1px solid #f59e0b; color: #92400e; padding: 8px 12px; border-radius: 8px; font-size: 12.5px; }
        .page { {{ $pdf ? '' : 'max-width: 182mm; margin: 0 auto;' }} }
        table { border-collapse: collapse; }
        .head { width: 100%; border-bottom: 2px solid #0f172a; text-align: center; padding-bottom: 2mm; }
        h1 { font-size: 14pt; margin: 0; }
        h2 { font-size: 11.5pt; margin: 1mm 0 0; }
        .badge { display: inline-block; margin-top: 1.5mm; padding: 0.6mm 3mm; border: 1.5px solid #b91c1c; color: #b91c1c; font-weight: bold; font-size: 9pt; letter-spacing: 0.5px; }
        .meta { width: 100%; margin-top: 2mm; font-size: 9.5pt; }
        .meta td { padding: 0.8mm 0; }
        .quick { margin-top: 4mm; border: 1px solid #94a3b8; padding: 2mm 3mm; }
        .quick b { display: block; margin-bottom: 1mm; font-size: 9.5pt; }
        .quick span { display: inline-block; min-width: 16mm; font-size: 10pt; padding: 0.4mm 0; }
        .stitle { margin-top: 5mm; background: #f1f5f9; border-top: 1px solid #94a3b8; border-bottom: 1px solid #94a3b8; padding: 1.5mm 2mm; font-weight: bold; }
        .rows { width: 100%; }
        .rows td { border-bottom: 1px solid #e2e8f0; padding: 1.8mm 1mm; vertical-align: top; }
        .qn { width: 9mm; font-weight: bold; }
        .q { color: #475569; font-size: 9pt; }
        .ans { margin-top: 0.8mm; font-weight: bold; color: #065f46; white-space: pre-line; }
        .none { margin-top: 0.8mm; color: #b45309; font-style: italic; }
        .qm { width: 14mm; text-align: right; font-weight: bold; white-space: nowrap; }
        .total { width: 100%; margin-top: 4mm; font-size: 10.5pt; }
        @media print { .actions, .warn { display: none; } }
    </style>
</head>
<body>
    @unless ($pdf)
        <div class="actions">
            <button type="button" onclick="window.print()">Print / Save as PDF</button>
            <a href="{{ request()->fullUrlWithQuery(['pdf' => 1]) }}">Quick PDF</a>
            <button type="button" onclick="window.close()">Close</button>
        </div>
        @if ($missing)
            <div class="warn">{{ $missing }} {{ $missing === 1 ? 'question has' : 'questions have' }} no answer yet. Add {{ $missing === 1 ? 'it' : 'them' }} in the paper editor: tap the correct option, or use “Add answer for the answer key”.</div>
        @endif
    @endunless
    <div class="page">
        <div class="head">
            <h1>{{ $institution->name }}</h1>
            <h2>{{ ($h['exam_title'] ?? '') ?: $paper->title }}</h2>
            <span class="badge">ANSWER KEY &amp; MARKING SCHEME — FOR TEACHERS ONLY</span>
        </div>
        <table class="meta"><tr>
            <td>Class: <b>{{ $paper->schoolClass?->name ?? '—' }}</b></td>
            <td>Subject: <b>{{ $paper->subject?->name ?? '—' }}</b></td>
            @if ($paper->version)<td>Paper: <b>{{ $paper->version }}</b></td>@endif
            <td style="text-align:right">Total marks: <b>{{ $n($paper->total_marks) }}</b></td>
        </tr></table>

        @if ($objective > 1)
            {{-- One line per objective answer, for quick checking. --}}
            @php($k = 0)
            <div class="quick"><b>Quick key (objective questions)</b>
                @foreach ($sections as $sec)
                    @foreach ($sec['questions'] ?? [] as $q)
                        @php($k++)
                        @if (in_array($q['type'] ?? '', ['mcq', 'true_false'], true))
                            <span>{{ $k }}. {{ isset($q['answer_index']) && $q['answer_index'] !== null ? ($q['type'] === 'mcq' ? '('.($letters[$q['answer_index']] ?? '?').')' : ($q['options'][$q['answer_index']]['text'] ?? '')) : '—' }}</span>
                        @endif
                    @endforeach
                @endforeach
            </div>
        @endif

        @foreach ($sections as $sec)
            @php($secMarks = collect($sec['questions'] ?? [])->sum('marks'))
            @if (($sec['title'] ?? '') !== '')<div class="stitle">{{ $sec['title'] }}@if ($secMarks) <span style="font-weight:normal">({{ $n($secMarks) }} marks)</span>@endif</div>@endif
            <table class="rows">
                @foreach ($sec['questions'] ?? [] as $q)
                    @php($qn++)
                    @php($plain = trim(html_entity_decode(strip_tags((string) ($q['text'] ?? '')), ENT_QUOTES)))
                    <tr>
                        <td class="qn">{{ $qn }}.</td>
                        <td>
                            <div class="q">{{ \Illuminate\Support\Str::limit($plain !== '' ? $plain : ($q['text_ur'] ?? ''), 160) }}</div>
                            @if (in_array($q['type'] ?? '', ['mcq', 'true_false'], true))
                                @if (isset($q['answer_index']) && $q['answer_index'] !== null)
                                    @php($o = $q['options'][$q['answer_index']] ?? [])
                                    <div class="ans">@if ($q['type'] === 'mcq')({{ $letters[$q['answer_index']] ?? '?' }}) @endif{{ $o['text'] ?? '' }}@if (($o['text_ur'] ?? '') !== '') <span class="ur" lang="ur" dir="rtl">{{ $o['text_ur'] }}</span>@endif</div>
                                @else
                                    <div class="none">Correct option not marked</div>
                                @endif
                            @elseif (trim((string) ($q['answer'] ?? '')) !== '')
                                <div class="ans">{{ $q['answer'] }}</div>
                            @else
                                <div class="none">No answer added</div>
                            @endif
                        </td>
                        <td class="qm">{{ $n($q['marks'] ?? 0) }} {{ (float) ($q['marks'] ?? 0) === 1.0 ? 'mark' : 'marks' }}</td>
                    </tr>
                @endforeach
            </table>
        @endforeach
        <table class="total"><tr><td></td><td style="text-align:right">Total: <b>{{ $n($paper->total_marks) }} marks</b> · {{ $all->count() }} questions</td></tr></table>
    </div>
</body>
</html>
