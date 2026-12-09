{{-- Hero product preview. All figures are SAMPLE DATA (labelled in the frame). --}}
@php
    $stats = [
        ['Total students', '486', '+12 this month', 'graduation-cap', 'text-primary bg-primary/10'],
        ['Present today', '452', '93% attendance', 'user-check', 'text-success bg-success/10'],
        ['Collected (Dec)', 'Rs 6.8L', '412 receipts', 'wallet', 'text-secondary bg-secondary/10'],
        ['Pending fees', 'Rs 1.1L', '58 students', 'hand-coins', 'text-amber-600 bg-accent/15 dark:text-accent'],
    ];
    $week = [['Mon', 94], ['Tue', 91], ['Wed', 95], ['Thu', 89], ['Fri', 92], ['Sat', 93]];
    $admissions = [['Ayesha Noor', 'Class 3 · A', 'AN'], ['Hamza Iqbal', 'Class 7 · B', 'HI'], ['Zara Ahmed', 'Prep · A', 'ZA']];
@endphp
<x-public.browser-frame label="taleemerp.store/app/al-noor/dashboard" class="text-left">
    <div class="grid grid-cols-[3.25rem_1fr] sm:grid-cols-[11rem_1fr]">
        <aside class="hidden min-h-full flex-col gap-1 bg-sidebar p-2.5 text-sidebar-foreground sm:flex" aria-hidden="true">
            <div class="mb-2 flex items-center gap-2 px-1.5 py-1"><img src="/favicon.svg" class="size-6" alt=""><span class="text-xs font-semibold text-white">Al-Noor School</span></div>
            @foreach ([['layout-dashboard', 'Dashboard', true], ['graduation-cap', 'Students', false], ['calendar-check', 'Attendance', false], ['wallet', 'Fees', false], ['file-text', 'Exams', false], ['banknote', 'Payroll', false], ['chart-column', 'Reports', false]] as [$i, $l, $a])
                <div class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-[11px] {{ $a ? 'bg-primary text-primary-foreground' : 'text-sidebar-foreground/80' }}"><x-icon :name="$i" class="size-3.5" />{{ $l }}</div>
            @endforeach
        </aside>
        <aside class="flex flex-col items-center gap-2 bg-sidebar py-3 sm:hidden" aria-hidden="true">
            <img src="/favicon.svg" class="size-6" alt="">
            @foreach (['layout-dashboard', 'graduation-cap', 'calendar-check', 'wallet', 'file-text'] as $k => $i)
                <span class="flex size-7 items-center justify-center rounded-md {{ $k === 0 ? 'bg-primary text-primary-foreground' : 'text-sidebar-foreground/70' }}"><x-icon :name="$i" class="size-3.5" /></span>
            @endforeach
        </aside>

        <div class="min-w-0 space-y-3 bg-background p-3 sm:p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-[10px] text-muted-foreground">Wednesday, 9 December</p>
                    <p class="text-sm font-semibold">Good morning, Ayesha</p>
                </div>
                <span class="flex items-center gap-1.5 rounded-full border bg-card px-2 py-1 text-[10px] text-muted-foreground"><span class="mk-live size-1.5 rounded-full bg-success"></span> Main Campus</span>
            </div>

            <div class="grid grid-cols-2 gap-2 xl:grid-cols-4">
                @foreach ($stats as $n => [$label, $value, $hint, $icon, $tone])
                    <div class="mk-pop rounded-xl border bg-card p-2.5" style="--d: {{ 0.15 + $n * 0.08 }}s">
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] text-muted-foreground">{{ $label }}</span>
                            <span class="flex size-6 items-center justify-center rounded-md {{ $tone }}"><x-icon :name="$icon" class="size-3.5" /></span>
                        </div>
                        <p class="mt-1 font-heading text-base font-bold tabular-nums sm:text-lg">{{ $value }}</p>
                        <p class="text-[10px] text-muted-foreground">{{ $hint }}</p>
                    </div>
                @endforeach
            </div>

            <div class="grid gap-2 md:grid-cols-5">
                <div class="rounded-xl border bg-card p-3 md:col-span-3">
                    <div class="flex items-center justify-between">
                        <p class="text-xs font-semibold">Attendance this week</p>
                        <span class="text-[10px] text-muted-foreground">% present</span>
                    </div>
                    <div class="mt-3 flex h-24 items-end gap-2 sm:h-28">
                        @foreach ($week as $n => [$day, $pct])
                            <div class="flex h-full flex-1 flex-col items-center justify-end gap-1">
                                <div class="mk-bar w-full max-w-9 rounded-t-md bg-gradient-to-t from-primary/70 to-primary" style="--h: {{ ($pct - 80) * 5 }}%; --d: {{ 0.3 + $n * 0.07 }}s"></div>
                                <span class="text-[9px] text-muted-foreground">{{ $day }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="rounded-xl border bg-card p-3 md:col-span-2">
                    <p class="text-xs font-semibold">Recent admissions</p>
                    <ul class="mt-2 space-y-2">
                        @foreach ($admissions as [$name, $class, $ini])
                            <li class="flex items-center gap-2">
                                <span class="flex size-7 items-center justify-center rounded-full bg-primary/10 text-[10px] font-semibold text-primary">{{ $ini }}</span>
                                <span class="min-w-0 flex-1"><span class="block truncate text-[11px] font-medium">{{ $name }}</span><span class="block text-[10px] text-muted-foreground">{{ $class }}</span></span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <div class="rounded-xl border bg-card p-3">
                <p class="text-xs font-semibold">Recent activity</p>
                <ul class="mt-2 space-y-1.5 text-[11px]">
                    <li class="flex items-center gap-2"><span class="size-1.5 rounded-full bg-success"></span><span class="truncate"><b class="font-medium">Bilal</b> collected Rs 2,500 from Ahmed Raza (Class 5-A)</span><span class="ml-auto shrink-0 text-[10px] text-muted-foreground">2m</span></li>
                    <li class="flex items-center gap-2"><span class="size-1.5 rounded-full bg-info"></span><span class="truncate"><b class="font-medium">Sana</b> submitted attendance for Class 7-B</span><span class="ml-auto shrink-0 text-[10px] text-muted-foreground">14m</span></li>
                    <li class="flex items-center gap-2"><span class="size-1.5 rounded-full bg-secondary"></span><span class="truncate"><b class="font-medium">Exam office</b> published Mid-Term results</span><span class="ml-auto shrink-0 text-[10px] text-muted-foreground">1h</span></li>
                </ul>
            </div>
        </div>
    </div>
</x-public.browser-frame>
