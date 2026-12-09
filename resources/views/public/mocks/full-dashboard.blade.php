@php
    $enrolment = collect(['PG', 'Nur', 'Prep', '1', '2', '3', '4', '5', '6', '7', '8'])->zip([28, 34, 41, 46, 44, 49, 47, 52, 45, 39, 36])
        ->map(fn ($p) => ['class' => $p[0], 'students' => $p[1]])->values();
    $finance = collect(['Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'])->zip([5.9, 6.2, 6.4, 6.1, 6.6, 6.8], [1.6, 1.4, 1.2, 1.5, 1.3, 1.1])
        ->map(fn ($p) => ['month' => $p[0], 'collected' => $p[1], 'pending' => $p[2]])->values();
    $attendance = [['name' => 'Present', 'value' => 452], ['name' => 'Absent', 'value' => 21], ['name' => 'Leave', 'value' => 13]];
@endphp
<x-public.browser-frame label="taleemerp.store/app/al-noor/reports">
    <div class="space-y-3 bg-background p-3 sm:space-y-4 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div><p class="font-heading text-base font-semibold sm:text-lg">Institution overview</p><p class="text-xs text-muted-foreground">Session 2026–27 · Main Campus</p></div>
            <div class="flex gap-1 rounded-lg bg-muted p-1 text-[11px]"><span class="rounded-md bg-card px-2.5 py-1 font-medium shadow-sm">Charts</span><span class="px-2.5 py-1 text-muted-foreground">Table</span></div>
        </div>

        <div class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-4">
            @foreach ([['Students enrolled', '486', 'graduation-cap', 'text-primary bg-primary/10'], ['Attendance today', '93%', 'calendar-check', 'text-success bg-success/10'], ['Collected this month', 'Rs 6.8L', 'wallet', 'text-secondary bg-secondary/10'], ['Pending fees', 'Rs 1.1L', 'hand-coins', 'text-amber-600 bg-accent/15 dark:text-accent']] as [$l, $v, $i, $t])
                <div class="rounded-xl border bg-card p-3"><div class="flex items-center justify-between"><span class="text-[11px] text-muted-foreground">{{ $l }}</span><span class="flex size-7 items-center justify-center rounded-lg {{ $t }}"><x-icon :name="$i" class="size-4" /></span></div><p class="mt-1.5 font-heading text-lg font-bold tabular-nums sm:text-xl">{{ $v }}</p></div>
            @endforeach
        </div>

        <div class="grid gap-3 lg:grid-cols-3">
            <div class="rounded-xl border bg-card p-3 sm:p-4 lg:col-span-2">
                <div class="flex items-center justify-between"><p class="text-sm font-semibold">Monthly fee overview</p><span class="text-[11px] text-muted-foreground">Rs lakh</span></div>
                <div class="mk-chart mt-2 h-56" data-chart="finance" data-points='@json($finance)'><div class="skeleton h-full rounded-lg"></div></div>
            </div>
            <div class="rounded-xl border bg-card p-3 sm:p-4">
                <p class="text-sm font-semibold">Attendance today</p>
                <div class="mk-chart mt-2 h-56" data-chart="attendance" data-points='@json($attendance)'><div class="skeleton h-full rounded-lg"></div></div>
            </div>
        </div>

        <div class="grid gap-3 lg:grid-cols-3">
            <div class="rounded-xl border bg-card p-3 sm:p-4 lg:col-span-2">
                <div class="flex items-center justify-between"><p class="text-sm font-semibold">Enrolment by class</p><span class="text-[11px] text-muted-foreground">students</span></div>
                <div class="mk-chart mt-2 h-52" data-chart="enrolment" data-points='@json($enrolment)'><div class="skeleton h-full rounded-lg"></div></div>
            </div>
            <div class="space-y-3">
                <div class="rounded-xl border bg-card p-3 sm:p-4">
                    <p class="text-sm font-semibold">Recent admissions</p>
                    <ul class="mt-2 space-y-2 text-xs">
                        @foreach ([['Ayesha Noor', 'Class 3-A', 'Today'], ['Hamza Iqbal', 'Class 7-B', 'Yesterday'], ['Zara Ahmed', 'Prep-A', '7 Dec']] as [$n, $c, $d])
                            <li class="flex items-center gap-2"><span class="flex size-7 items-center justify-center rounded-full bg-primary/10 text-[10px] font-semibold text-primary">{{ collect(explode(' ', $n))->map(fn ($w) => $w[0])->join('') }}</span><span class="flex-1"><span class="block font-medium">{{ $n }}</span><span class="text-[11px] text-muted-foreground">{{ $c }}</span></span><span class="text-[11px] text-muted-foreground">{{ $d }}</span></li>
                        @endforeach
                    </ul>
                </div>
                <div class="rounded-xl border bg-card p-3 sm:p-4">
                    <p class="text-sm font-semibold">Recent activity</p>
                    <ul class="mt-2 space-y-1.5 text-xs">
                        <li class="flex gap-2"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-success"></span>Fee received · Rs 3,000 · Fatima Noor</li>
                        <li class="flex gap-2"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-info"></span>Attendance submitted · Class 4-B</li>
                        <li class="flex gap-2"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-secondary"></span>Payroll finalised · December</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</x-public.browser-frame>
