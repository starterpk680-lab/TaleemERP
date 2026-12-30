{{-- Sample of the parent's home screen in the Android app (made-up data, labelled "Sample"). --}}
<div class="flex justify-center">
    <div class="relative w-[19rem] max-w-full rounded-[2.4rem] border-[10px] border-slate-900 bg-background shadow-2xl shadow-slate-900/25 dark:border-slate-700">
        <div class="absolute top-0 left-1/2 h-5 w-24 -translate-x-1/2 rounded-b-2xl bg-slate-900 dark:bg-slate-700" aria-hidden="true"></div>
        <div class="space-y-3 px-3.5 pt-7 pb-4">
            <div class="flex items-center justify-between gap-2">
                <div class="flex min-w-0 items-center gap-2">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-[11px] font-semibold text-primary">AR</span>
                    <div class="min-w-0"><p class="truncate text-sm font-semibold">Ahmed Raza</p><p class="text-[10px] text-muted-foreground">Class 5-A · 2 children</p></div>
                </div>
                <span class="shrink-0 rounded-full bg-accent/15 px-2 py-0.5 text-[9px] font-semibold text-amber-700 uppercase dark:text-accent">Sample</span>
            </div>
            <div class="flex items-start gap-2 rounded-xl border border-primary/20 bg-primary/5 p-2">
                <span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground"><x-icon name="bell" class="size-3" /></span>
                <span class="min-w-0 text-[10px] leading-snug"><b class="block text-[11px]">Result published</b>December monthly test · 84% · position 3</span>
            </div>
            <div class="grid grid-cols-2 gap-1.5 text-[10px]">
                <div class="rounded-xl border bg-card p-2"><p class="text-muted-foreground">Attendance · Dec</p><b class="block text-sm text-success">92%</b><span class="text-muted-foreground">1 absent · 1 leave</span></div>
                <div class="rounded-xl border bg-card p-2"><p class="text-muted-foreground">Balance due</p><b class="block text-sm text-amber-700 dark:text-accent">Rs 2,500</b><span class="text-muted-foreground">Due 10 Jan</span></div>
                <div class="rounded-xl border bg-card p-2"><p class="text-muted-foreground">Homework</p><b class="block text-sm">2 to hand in</b><span class="text-muted-foreground">English, Maths</span></div>
                <div class="rounded-xl border bg-card p-2"><p class="text-muted-foreground">Diary</p><b class="block text-sm">Today</b><span class="text-muted-foreground">Science project</span></div>
            </div>
            <div class="rounded-xl border bg-card p-2">
                <div class="flex items-center justify-between text-[10px]"><span class="font-semibold">Notices</span><span class="text-muted-foreground">See all</span></div>
                <p class="mt-1 truncate text-[10px] text-muted-foreground">Winter vacation from 22 December</p>
                <p class="truncate text-[10px] text-muted-foreground">Parent–teacher meeting on Saturday</p>
            </div>
            <div class="grid grid-cols-5 gap-1 border-t pt-2 text-center text-[8.5px] text-muted-foreground">
                @foreach ([['house', 'Home', true], ['calendar-check', 'Attendance', false], ['wallet', 'Fees', false], ['file-text', 'Results', false], ['message-circle', 'Chat', false]] as [$icon, $label, $on])
                    <span class="flex flex-col items-center gap-0.5 {{ $on ? 'font-semibold text-primary' : '' }}"><x-icon :name="$icon" class="size-3.5" />{{ $label }}</span>
                @endforeach
            </div>
        </div>
    </div>
</div>
