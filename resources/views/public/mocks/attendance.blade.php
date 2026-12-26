@php $list = [['Ahmed Raza', 12, 'P', 0], ['Fatima Noor', 13, 'P', 1], ['Usman Tariq', 14, 'A', 3], ['Maryam Ali', 15, 'L', 0], ['Hassan Javed', 16, 'P', 0]]; @endphp
<div class="flex justify-center">
    <div class="relative w-[19rem] max-w-full rounded-[2.4rem] border-[10px] border-slate-900 bg-background shadow-2xl shadow-slate-900/25 dark:border-slate-700">
        <div class="absolute top-0 left-1/2 h-5 w-24 -translate-x-1/2 rounded-b-2xl bg-slate-900 dark:bg-slate-700" aria-hidden="true"></div>
        <div class="space-y-3 px-3.5 pt-7 pb-4">
            <div class="flex items-center justify-between">
                <div><p class="text-[10px] text-muted-foreground">Mark attendance</p><p class="text-sm font-semibold">Class 5 · A · Today</p></div>
                <span class="rounded-full bg-accent/15 px-2 py-0.5 text-[9px] font-semibold text-amber-700 uppercase dark:text-accent">Sample</span>
            </div>
            <div class="grid grid-cols-3 gap-1.5 text-center text-[10px]">
                <div class="rounded-lg bg-success/10 py-1.5 text-success"><b class="block text-sm">28</b>Present</div>
                <div class="rounded-lg bg-destructive/10 py-1.5 text-destructive"><b class="block text-sm">2</b>Absent</div>
                <div class="rounded-lg bg-info/10 py-1.5 text-info"><b class="block text-sm">1</b>Leave</div>
            </div>
            <ul class="space-y-1.5">
                @foreach ($list as [$name, $roll, $s, $absent])
                    <li class="rounded-xl border bg-card p-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="min-w-0"><span class="block truncate text-[11px] font-medium">{{ $roll }}. {{ $name }}</span>
                                @if ($absent >= 3)<span class="text-[9px] text-destructive">Absent {{ $absent }} days in a row</span>@elseif ($absent > 0)<span class="text-[9px] text-muted-foreground">Absent {{ $absent }} of last 7 days</span>@endif
                            </span>
                            <span class="flex shrink-0 gap-1">
                                @foreach (['P' => 'bg-success text-white', 'A' => 'bg-destructive text-white', 'L' => 'bg-info text-white'] as $k => $on)
                                    <span class="flex size-6 items-center justify-center rounded-md text-[10px] font-semibold {{ $s === $k ? $on : 'bg-muted text-muted-foreground' }}">{{ $k }}</span>
                                @endforeach
                            </span>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="rounded-xl bg-primary py-2 text-center text-xs font-semibold text-primary-foreground">Save attendance</div>
        </div>
    </div>
</div>
