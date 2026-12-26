<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · {{ $institution->name }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        * { box-sizing: border-box; }
        body { font-family: 'Inter', 'Segoe UI', system-ui, sans-serif; color: #0f172a; margin: 0; padding: 24px; font-size: 12px; }
        header { display: flex; align-items: center; gap: 14px; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 14px; }
        header img { width: 52px; height: 52px; object-fit: contain; }
        h1 { margin: 0; font-size: 20px; }
        .sub { color: #475569; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #cbd5e1; padding: 6px; vertical-align: top; text-align: left; }
        thead th { background: #f1f5f9; font-size: 11px; }
        thead th span { display: block; font-weight: 400; color: #64748b; }
        tbody th { background: #f8fafc; width: 90px; }
        td.break { background: #f1f5f9; color: #64748b; text-align: center; font-style: italic; }
        .subj { font-weight: 600; }
        .meta { color: #475569; font-size: 11px; }
        footer { margin-top: 12px; color: #64748b; font-size: 10px; display: flex; justify-content: space-between; }
        .actions { margin-bottom: 16px; }
        .actions button { font: inherit; padding: 8px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; }
        @media print { .actions { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="actions"><button type="button" onclick="window.print()">Print</button> <button type="button" onclick="window.close()">Close</button></div>
    <header>
        @if ($institution->logoUrl())<img src="{{ $institution->logoUrl() }}" alt="">@endif
        <div>
            <h1>{{ $institution->name }}</h1>
            <div class="sub">{{ $title }} · Session {{ $session->name }}</div>
        </div>
    </header>
    <table>
        <thead>
            <tr>
                <th>Day</th>
                @foreach ($periods as $p)
                    <th>{{ $p->name }}<span>{{ substr($p->starts_at, 0, 5) }}–{{ substr($p->ends_at, 0, 5) }}</span></th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($days as $d => $dayName)
                <tr>
                    <th>{{ $dayName }}</th>
                    @foreach ($periods as $p)
                        @if ($p->is_break)
                            <td class="break">{{ $p->name }}</td>
                        @else
                            @php $e = $entries->get($d.'-'.$p->id); @endphp
                            <td>
                                @if ($e)
                                    <div class="subj">{{ $e['subject'] ?? '—' }}</div>
                                    <div class="meta">{{ $mode === 'section' ? ($e['teacher'] ?? '') : ($e['section'] ?? '') }}{{ $e['room'] ? ' · '.$e['room'] : '' }}</div>
                                @endif
                            </td>
                        @endif
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    <footer><span>Printed {{ now()->timezone(config('taleem.timezone'))->format('d M Y, h:i A') }}</span><span>TaleemERP</span></footer>
</body>
</html>
