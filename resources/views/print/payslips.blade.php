@php($money = fn ($v) => number_format((float) $v, 0))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Payslips · {{ $month }}</title>
    <style>
        @if (! $pdf) @page { size: A4; margin: 10mm; } @endif
        body { font-family: {!! $pdf ? 'dejavusans' : "'Inter', 'Segoe UI', system-ui, sans-serif" !!}; color: #0f172a; margin: 0; font-size: 9.5pt; }
        .actions { margin: 16px auto; text-align: center; }
        .actions button, .actions a { font: inherit; font-size: 13px; padding: 7px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; color: #0f172a; text-decoration: none; margin: 0 3px; display: inline-block; }
        .slip { {{ $pdf ? '' : 'max-width: 190mm; margin: 0 auto 10mm;' }} border: 1px solid #94a3b8; padding: 6mm; page-break-after: always; }
        .slip:last-child { page-break-after: auto; }
        table { width: 100%; border-collapse: collapse; }
        h1 { font-size: 13pt; margin: 0; }
        .muted { color: #475569; }
        .small { font-size: 8pt; }
        .info td { padding: 1.5px 0; vertical-align: top; }
        .info td.k { color: #475569; width: 28%; }
        .cols td.col { width: 50%; vertical-align: top; }
        .lines th { text-align: left; border-bottom: 1px solid #475569; padding: 3px 2px; font-size: 8.5pt; }
        .lines td { padding: 3px 2px; border-bottom: 1px dotted #cbd5e1; }
        .r { text-align: right; }
        .tot td { font-weight: bold; border-top: 1px solid #0f172a; }
        .net { margin-top: 5mm; background: #f1f5f9; padding: 3mm; }
        .net td { font-size: 12pt; font-weight: bold; }
        .sign td { padding-top: 14mm; width: 50%; }
        .line { border-top: 1px solid #475569; width: 60%; padding-top: 1mm; text-align: center; font-size: 8pt; color: #475569; }
        @media print { .actions { display: none; } .slip { margin: 0; } }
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
    @foreach ($slips as $s)
        @php($e = $s->employee)
        @php($a = $s->attendance ?? [])
        <div class="slip">
            <table>
                <tr>
                    <td><h1>{{ $institution->name }}</h1><div class="muted small">{{ collect([$institution->address, $phone])->filter()->implode(' · ') }}</div></td>
                    <td class="r"><b>SALARY SLIP</b><div class="small">{{ $month }}</div>@if ($run->status !== 'finalized')<div class="small" style="color:#b45309">DRAFT — not final</div>@endif</td>
                </tr>
            </table>
            <hr style="border:0;border-top:1px solid #94a3b8;margin:4mm 0">
            <table class="cols"><tr>
                <td class="col"><table class="info">
                    <tr><td class="k">Name</td><td><b>{{ $e->name }}</b></td></tr>
                    <tr><td class="k">Employee no.</td><td>{{ $e->employee_no }}</td></tr>
                    <tr><td class="k">Designation</td><td>{{ $e->designation ?? '—' }}{{ $e->department ? ' · '.$e->department : '' }}</td></tr>
                    @if ($e->cnic)<tr><td class="k">CNIC</td><td>{{ substr($e->cnic, 0, 5).'-'.substr($e->cnic, 5, 7).'-'.substr($e->cnic, 12) }}</td></tr>@endif
                </table></td>
                <td class="col"><table class="info">
                    <tr><td class="k">Working days</td><td>{{ $a['working_days'] ?? $run->working_days }}</td></tr>
                    <tr><td class="k">Attendance</td><td>{{ $a['present'] ?? 0 }} P · {{ $a['absent'] ?? 0 }} A · {{ $a['late'] ?? 0 }} L · {{ $a['half_day'] ?? 0 }} H · {{ $a['leave'] ?? 0 }} Lv</td></tr>
                    @if (($a['deduct_days'] ?? 0) > 0)<tr><td class="k">Days deducted</td><td>{{ rtrim(rtrim(number_format($a['deduct_days'], 1), '0'), '.') }}{{ ($a['unpaid_leave'] ?? 0) > 0 ? ' (incl. '.$a['unpaid_leave'].' unpaid leave)' : '' }}</td></tr>@endif
                    <tr><td class="k">Salary method</td><td>{{ $e->salary_method === 'bank' ? 'Bank'.($e->bank_name ? ' · '.$e->bank_name : '').($e->bank_account_no ? ' ····'.substr($e->bank_account_no, -4) : '') : 'Cash' }}</td></tr>
                </table></td>
            </tr></table>
            <table class="cols" style="margin-top:4mm"><tr>
                <td class="col" style="padding-right:3mm">
                    <table class="lines">
                        <tr><th>Earnings</th><th class="r">Rs</th></tr>
                        <tr><td>Basic salary{{ $s->prorate < 1 ? ' ('.round($s->prorate * 100).'% of month)' : '' }}</td><td class="r">{{ $money((float) $s->basic * $s->prorate) }}</td></tr>
                        @foreach ($s->earnings as $x)<tr><td>{{ $x['name'] }}</td><td class="r">{{ $money($x['amount']) }}</td></tr>@endforeach
                        @if ((float) $s->bonus > 0)<tr><td>Bonus{{ $s->bonus_note ? ' — '.$s->bonus_note : '' }}</td><td class="r">{{ $money($s->bonus) }}</td></tr>@endif
                        <tr class="tot"><td>Gross</td><td class="r">{{ $money($s->gross) }}</td></tr>
                    </table>
                </td>
                <td class="col" style="padding-left:3mm">
                    <table class="lines">
                        <tr><th>Deductions</th><th class="r">Rs</th></tr>
                        @foreach ($s->deductions as $x)<tr><td>{{ $x['name'] }}</td><td class="r">{{ $money($x['amount']) }}</td></tr>@endforeach
                        @if ((float) $s->absent_deduction > 0)<tr><td>Absence</td><td class="r">{{ $money($s->absent_deduction) }}</td></tr>@endif
                        @if ((float) $s->advance_deduction > 0)<tr><td>Advance recovery</td><td class="r">{{ $money($s->advance_deduction) }}</td></tr>@endif
                        @if ((float) $s->other_deduction > 0)<tr><td>{{ $s->other_deduction_note ?: 'Other' }}</td><td class="r">{{ $money($s->other_deduction) }}</td></tr>@endif
                        @if ((float) $s->total_deductions == 0)<tr><td class="muted">None</td><td></td></tr>@endif
                        <tr class="tot"><td>Total deductions</td><td class="r">{{ $money($s->total_deductions) }}</td></tr>
                    </table>
                </td>
            </tr></table>
            <table class="net"><tr><td>Net salary</td><td class="r">Rs {{ $money($s->net) }}</td></tr></table>
            @if ($s->payments->isNotEmpty())
                <div class="small" style="margin-top:2mm">Paid: @foreach ($s->payments as $p){{ $p->paid_on->format('d M Y') }} · Rs {{ $money($p->amount) }} ({{ $methods[$p->method] ?? $p->method }}{{ $p->reference ? ' '.$p->reference : '' }})@if (! $loop->last); @endif @endforeach</div>
            @endif
            <table class="sign"><tr><td><div class="line">Employee signature</div></td><td><div class="line" style="margin-left:auto">Authorised signature</div></td></tr></table>
            <div class="muted small" style="text-align:center;margin-top:3mm">Computer-generated salary slip · {{ now(config('taleem.timezone'))->format('d M Y') }}</div>
        </div>
    @endforeach
</body>
</html>
