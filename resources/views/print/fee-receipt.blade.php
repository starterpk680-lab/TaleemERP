@php
    $thermal = $size === 'thermal';
    $total = $payments->where('status', 'valid')->sum('amount');
    $first = $payments->first();
    $reversed = $payments->every(fn ($p) => $p->status === 'reversed');
    $money = fn ($v) => 'Rs '.number_format((float) $v, 0);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Receipt {{ $group }}</title>
    <style>
        @if (! $pdf) @page { size: {{ $thermal ? '80mm auto' : strtoupper($size) }}; margin: {{ $thermal ? '3mm' : '8mm' }}; } @endif
        body { font-family: {!! $pdf ? 'dejavusans' : "'Inter', 'Segoe UI', system-ui, sans-serif" !!}; color: #0f172a; margin: 0; font-size: {{ $thermal ? '8.5pt' : '9.5pt' }}; }
        .wrap { {{ $pdf ? '' : 'max-width: '.($thermal ? '76mm' : ($size === 'a4' ? '190mm' : '135mm')).'; margin: 16px auto;' }} }
        .actions { margin: 16px auto; text-align: center; }
        .actions button, .actions a { font: inherit; font-size: 13px; padding: 7px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; color: #0f172a; text-decoration: none; margin: 0 3px; display: inline-block; }
        table { width: 100%; border-collapse: collapse; }
        .head td { vertical-align: top; }
        h1 { font-size: {{ $thermal ? '11pt' : '13pt' }}; margin: 0; }
        .muted { color: #475569; }
        .small { font-size: {{ $thermal ? '7pt' : '8pt' }}; }
        .tag { display: inline-block; border: 1px solid #0f766e; color: #0f766e; border-radius: 4px; padding: 1px 6px; font-weight: bold; font-size: 8pt; }
        .void { border-color: #b91c1c; color: #b91c1c; }
        .items th { text-align: left; border-bottom: 1px solid #94a3b8; padding: 3px 2px; font-size: 8pt; color: #475569; }
        .items td { padding: 3px 2px; border-bottom: 1px dotted #cbd5e1; vertical-align: top; }
        .r { text-align: right; }
        .total td { font-weight: bold; border-top: 1.5px solid #0f172a; padding-top: 5px; font-size: {{ $thermal ? '10pt' : '11pt' }}; }
        .stu { margin-top: 8px; font-weight: bold; }
        .sign { margin-top: 26px; }
        .sign td { width: 50%; }
        .line { border-top: 1px solid #475569; padding-top: 2px; width: 70%; text-align: center; }
        hr { border: 0; border-top: 1px dashed #94a3b8; margin: 8px 0; }
        @media print { .actions { display: none; } .wrap { margin: 0; } }
    </style>
</head>
<body>
    @unless ($pdf)
        <div class="actions">
            <button type="button" onclick="window.print()">Print</button>
            <a href="?size=a5">A5</a><a href="?size=a4">A4</a><a href="?size=thermal">Thermal 80 mm</a>
            <a href="{{ request()->url() }}/pdf?size={{ $size }}">PDF</a>
            <button type="button" onclick="window.close()">Close</button>
        </div>
    @endunless
    <div class="wrap">
        <table class="head">
            <tr>
                @if (! $thermal && ! $pdf && $institution->logoUrl())<td style="width: 52px"><img src="{{ $institution->logoUrl() }}" alt="" style="width: 44px; height: 44px"></td>@endif
                <td>
                    <h1>{{ $institution->name }}</h1>
                    <div class="muted small">{{ collect([$institution->address, $phone])->filter()->implode(' · ') }}</div>
                </td>
                <td class="r" style="white-space: nowrap">
                    <span class="tag {{ $reversed ? 'void' : '' }}">{{ $reversed ? 'REVERSED' : 'FEE RECEIPT' }}</span>
                    <div class="small" style="margin-top: 4px">No. <b>{{ $group }}</b></div>
                    <div class="small">{{ $first->paid_on->format('d M Y') }}</div>
                </td>
            </tr>
        </table>
        <hr>
        @foreach ($payments as $p)
            <div class="stu">{{ $p->student?->name }} <span class="muted small">· {{ $p->student?->admission_no }}{{ $p->student?->currentEnrollment ? ' · '.$p->student->currentEnrollment->label() : '' }}</span>
                @if ($payments->count() > 1)<span class="muted small"> · {{ $p->receipt_no }}</span>@endif
                @if ($p->status === 'reversed' && ! $reversed)<span class="tag void">REVERSED</span>@endif
            </div>
            @if ($loop->first && $p->student?->father_name)<div class="small muted">{{ $p->student->gender === 'female' ? 'D/o' : 'S/o' }} {{ $p->student->father_name }}</div>@endif
            <table class="items" style="margin-top: 4px">
                <tr><th>Details</th><th class="r">Paid</th></tr>
                @foreach ($p->allocations as $a)
                    <tr>
                        <td>{{ $a->invoice->title }} <span class="muted small">({{ $a->invoice->invoice_no }})</span>
                            @if ((float) $a->discount > 0)<div class="small muted">Discount {{ $money($a->discount) }}{{ $p->discount_reason ? ' — '.$p->discount_reason : '' }}</div>@endif
                        </td>
                        <td class="r">{{ $money($a->amount) }}</td>
                    </tr>
                @endforeach
            </table>
            @if ($showBalance && $p->status === 'valid')
                <div class="small muted r" style="margin-top: 2px">Balance still due: {{ $money($balances[$p->student_id] ?? 0) }}</div>
            @endif
        @endforeach
        <table class="total" style="margin-top: 6px"><tr><td>Total received</td><td class="r">{{ $money($total) }}</td></tr></table>
        <div class="small" style="margin-top: 4px">Paid by {{ $methods[$first->method] ?? $first->method }}{{ $first->reference ? ' · Ref. '.$first->reference : '' }}{{ $first->note ? ' · '.$first->note : '' }}</div>
        @if ($reversed)<div class="small" style="color: #b91c1c; margin-top: 4px">Reversed on {{ $first->reversed_at?->timezone(config('taleem.timezone'))->format('d M Y') }}: {{ $first->reverse_reason }}</div>@endif
        <table class="sign"><tr><td class="small muted">Received by: {{ $first->receiver?->name }}</td><td class="r"><div class="line small" style="margin-left: auto">Signature / stamp</div></td></tr></table>
        @if ($footer)<hr><div class="small muted" style="text-align: center">{{ $footer }}</div>@endif
        <div class="small muted" style="text-align: center; margin-top: 4px">Computer-generated receipt · {{ now(config('taleem.timezone'))->format('d M Y h:i A') }}</div>
    </div>
</body>
</html>
