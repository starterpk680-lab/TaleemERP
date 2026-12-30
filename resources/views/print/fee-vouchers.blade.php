@php($money = fn ($v) => number_format((float) $v, 0))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Fee vouchers · {{ $institution->name }}</title>
    <style>
        @page { size: A4 {{ count($copies) > 1 ? 'landscape' : 'portrait' }}; margin: 6mm; }
        * { box-sizing: border-box; }
        body { font-family: 'Inter', 'Segoe UI', system-ui, sans-serif; color: #0f172a; margin: 0; padding: 16px; font-size: 8pt; background: #f1f5f9; }
        .actions { margin-bottom: 12px; display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        .actions button, .actions a { font: inherit; font-size: 13px; padding: 7px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; color: inherit; text-decoration: none; }
        .actions span { color: #475569; font-size: 12px; }
        .page { display: flex; gap: 4mm; background: #fff; padding: 4mm; margin-bottom: 6mm; break-after: page; page-break-after: always; }
        .page:last-child { break-after: auto; page-break-after: auto; }
        .copy { flex: 1; border: 0.3mm solid #475569; padding: 3mm; min-width: 0; position: relative; }
        .copy + .copy::before { content: '✂'; position: absolute; left: -3.2mm; top: 45%; color: #94a3b8; font-size: 9pt; }
        .top { display: flex; justify-content: space-between; align-items: flex-start; gap: 2mm; border-bottom: 0.3mm solid #475569; padding-bottom: 2mm; }
        .top h1 { font-size: 10.5pt; margin: 0; }
        .label { font-weight: 700; font-size: 7pt; text-transform: uppercase; letter-spacing: .04em; border: 0.3mm solid #0f172a; padding: 0.5mm 1.5mm; white-space: nowrap; }
        .muted { color: #475569; }
        .grid { display: grid; grid-template-columns: auto 1fr; gap: 0.6mm 2mm; margin: 2mm 0; }
        .grid b { font-weight: 600; color: #475569; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 1mm 0.5mm; border-bottom: 0.2mm solid #cbd5e1; text-align: left; }
        th { font-size: 7pt; color: #475569; }
        .r { text-align: right; }
        .total td { font-weight: 700; font-size: 9.5pt; border-top: 0.4mm solid #0f172a; border-bottom: none; }
        .due { margin-top: 2mm; padding: 1.5mm; background: #f1f5f9; font-weight: 600; display: flex; justify-content: space-between; }
        .foot { margin-top: 2mm; font-size: 6.5pt; color: #475569; }
        .stamp { margin-top: 6mm; display: flex; justify-content: space-between; font-size: 7pt; color: #475569; }
        .stamp span { border-top: 0.2mm solid #475569; padding-top: 0.5mm; min-width: 28mm; text-align: center; }
        @media print { body { padding: 0; background: #fff; } .actions { display: none; } .page { padding: 0; margin: 0; } * { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
</head>
<body>
    <div class="actions">
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
        @if (count($copies) > 1)<a href="{{ request()->fullUrlWithQuery(['copies' => 1]) }}">Parent copy only</a>@else<a href="{{ request()->fullUrlWithQuery(['copies' => null]) }}">3 copies</a>@endif
        <button type="button" onclick="window.close()">Close</button>
        <span>{{ $invoices->count() }} {{ \Illuminate\Support\Str::plural('voucher', $invoices->count()) }}{{ $invoices->count() >= 400 ? ' (first 400 — print one class at a time)' : '' }}</span>
    </div>
    @forelse ($invoices as $inv)
        @php($arrear = $arrears[$inv->student_id] ?? 0)
        @php($payable = $inv->balance() + $arrear)
        <div class="page">
            @foreach ($copies as $copy)
                <div class="copy">
                    <div class="top">
                        <div>
                            <h1>{{ $institution->name }}</h1>
                            <div class="muted">{{ collect([$institution->address, $phone])->filter()->implode(' · ') }}</div>
                        </div>
                        <div class="label">{{ $copy }}</div>
                    </div>
                    <div class="grid">
                        <b>Voucher</b><span>{{ $inv->invoice_no }}</span>
                        <b>Student</b><span><strong>{{ $inv->student?->name }}</strong> ({{ $inv->student?->admission_no }})</span>
                        @if ($inv->student?->father_name)<b>Father</b><span>{{ $inv->student->father_name }}</span>@endif
                        <b>Class</b><span>{{ trim(($inv->schoolClass?->name ?? '').' '.($inv->section?->name ?? '')) ?: '—' }}</span>
                        <b>For</b><span>{{ $inv->title }}</span>
                        <b>Issued</b><span>{{ $inv->issue_date->format('d M Y') }}</span>
                    </div>
                    <table>
                        <tr><th>Fee</th><th class="r">Rs</th></tr>
                        @foreach ($inv->items as $it)
                            <tr><td>{{ $it->description }}@if ((float) $it->discount > 0)<span class="muted"> (−{{ $money($it->discount) }}{{ $it->discount_reason ? ' '.$it->discount_reason : '' }})</span>@endif</td><td class="r">{{ $money($it->net) }}</td></tr>
                        @endforeach
                        @if ((float) $inv->late_fee > 0)<tr><td>Late fee</td><td class="r">{{ $money($inv->late_fee) }}</td></tr>@endif
                        @if ((float) $inv->paid > 0)<tr><td>Already paid</td><td class="r">−{{ $money($inv->paid) }}</td></tr>@endif
                        @if ($arrear > 0)<tr><td>Previous balance (arrears)</td><td class="r">{{ $money($arrear) }}</td></tr>@endif
                        <tr class="total"><td>Total payable</td><td class="r">{{ $money($payable) }}</td></tr>
                    </table>
                    <div class="due"><span>Due date</span><span>{{ $inv->due_date->format('d M Y') }}</span></div>
                    @if ($note)<div class="foot">{{ $note }}</div>@endif
                    <div class="stamp"><span>Received by</span><span>Stamp &amp; date</span></div>
                </div>
            @endforeach
        </div>
    @empty
        <p>No vouchers to print.</p>
    @endforelse
</body>
</html>
