@php($landscape = $c->orientation !== 'portrait')
@php($ur = $c->is_urdu)
<!DOCTYPE html>
<html lang="{{ $ur ? 'ur' : 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $c->title }} · {{ $c->serial_no }}</title>
    <style>
        @unless ($pdf)
        @font-face { font-family: 'Noto Nastaliq Urdu'; src: url('{{ asset('fonts/noto-nastaliq-urdu.woff2') }}') format('woff2'); font-display: block; }
        @page { size: A4 {{ $landscape ? 'landscape' : 'portrait' }}; margin: 8mm; }
        @endunless
        body { margin: 0; color: #1e293b; font-family: {!! $pdf ? 'dejavuserif' : "Georgia, 'Times New Roman', serif" !!}; }
        .actions { margin: 16px auto; text-align: center; font-family: system-ui, sans-serif; font-size: 13px; }
        .actions button, .actions a { font: inherit; padding: 7px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; color: #0f172a; text-decoration: none; margin: 0 3px; display: inline-block; }
        .sheet { {!! $pdf ? '' : 'width: '.($landscape ? '281mm' : '194mm').'; min-height: '.($landscape ? '194mm' : '281mm').'; margin: 0 auto 10mm; box-sizing: border-box;' !!} padding: 4mm; }
        .frame { {!! $c->border === 'none' ? '' : ($c->border === 'simple' ? 'border: 1.5px solid #334155;' : 'border: 5px double #92400e;') !!} padding: {{ $c->border === 'classic' ? '3mm' : '0' }}; {!! $pdf ? '' : 'min-height: '.($landscape ? '184mm' : '271mm').'; box-sizing: border-box;' !!} }
        .inner { {!! $c->border === 'classic' ? 'border: 1px solid #b45309;' : '' !!} padding: {{ $landscape ? '10mm 16mm' : '14mm 14mm' }}; text-align: center; {!! $pdf ? '' : 'min-height: '.($landscape ? '176mm' : '263mm').'; box-sizing: border-box;' !!} }
        .school { font-size: 22pt; font-weight: bold; letter-spacing: 0.5px; margin: 2mm 0 0; }
        .addr { font-size: 9pt; color: #64748b; font-family: {!! $pdf ? 'dejavusans' : 'system-ui, sans-serif' !!}; }
        .title { font-size: {{ $landscape ? '26pt' : '22pt' }}; color: #92400e; margin: {{ $landscape ? '7mm' : '10mm' }} 0 2mm; letter-spacing: 1px; }
        .meta { font-size: 9pt; color: #64748b; font-family: {!! $pdf ? 'dejavusans' : 'system-ui, sans-serif' !!}; }
        .body { font-size: {{ $landscape ? '13.5pt' : '13pt' }}; line-height: 1.75; margin: {{ $landscape ? '8mm' : '12mm' }} auto 0; max-width: {{ $landscape ? '230mm' : '170mm' }}; text-align: {{ $ur ? 'right' : 'justify' }}; }
        .body.ur { direction: rtl; font-family: {!! $pdf ? 'xbriyaz' : "'Noto Nastaliq Urdu', serif" !!}; line-height: {{ $pdf ? '1.9' : '2.4' }}; }
        table.sign { width: 100%; margin-top: {{ $landscape ? '18mm' : '28mm' }}; font-size: 10pt; font-family: {!! $pdf ? 'dejavusans' : 'system-ui, sans-serif' !!}; }
        table.sign td { width: 33%; text-align: center; vertical-align: bottom; }
        .line { border-top: 1px solid #475569; margin: 0 8mm; padding-top: 1.5mm; color: #475569; }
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
    <div class="sheet"><div class="frame"><div class="inner">
        @if ($logo)<img src="{{ $logo }}" alt="" style="width: 20mm; height: 20mm">@endif
        <div class="school">{{ $institution->name }}</div>
        @if ($institution->address || $phone)<div class="addr">{{ collect([$institution->address, $phone])->filter()->implode(' · ') }}</div>@endif
        <div class="title">{{ $c->title }}</div>
        <div class="meta">Serial no. {{ $c->serial_no }} · Date {{ $c->issued_on->format('d M Y') }}</div>
        <div class="body {{ $ur ? 'ur' : '' }}" @if ($ur) dir="rtl" lang="ur" @endif>{!! nl2br(e($c->body)) !!}</div>
        <table class="sign"><tr><td><div class="line">Class teacher</div></td><td>@if (! $pdf)<div style="color:#cbd5e1;font-size:8pt">School seal</div>@endif</td><td><div class="line">Principal</div></td></tr></table>
    </div></div></div>
</body>
</html>
