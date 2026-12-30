<x-public.browser-frame label="Students · Ahmed Raza">
    <div class="space-y-3 p-4 sm:p-5">
        <div class="flex flex-wrap items-center gap-4">
            <span class="flex size-14 items-center justify-center rounded-2xl bg-gradient-to-br from-primary to-secondary text-lg font-bold text-white">AR</span>
            <div class="min-w-0 flex-1">
                <p class="font-heading text-lg font-semibold">Ahmed Raza</p>
                <p class="text-xs text-muted-foreground">Admission no. ANS-2026-0142 · Roll no. 12</p>
            </div>
            <span class="rounded-full bg-success/10 px-2.5 py-1 text-xs font-medium text-success">Active</span>
        </div>
        <div class="flex gap-1 overflow-x-auto rounded-lg bg-muted p-1 text-xs">
            @foreach (['Profile', 'Academics', 'Fees', 'Attendance', 'Documents'] as $i => $t)
                <span class="rounded-md px-3 py-1.5 whitespace-nowrap {{ $i === 0 ? 'bg-card font-medium shadow-sm' : 'text-muted-foreground' }}">{{ $t }}</span>
            @endforeach
        </div>
        <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
            @foreach ([['Class', '5 · Section A'], ['Session', '2026–27'], ['Date of birth', '14 Mar 2016'], ['Father', 'Raza Hussain'], ['Parent mobile', '0300-1234567'], ['B-Form', '35202-•••••••-1']] as [$k, $v])
                <div class="rounded-xl border bg-background/60 p-3"><dt class="text-[11px] text-muted-foreground">{{ $k }}</dt><dd class="mt-0.5 truncate font-medium">{{ $v }}</dd></div>
            @endforeach
        </dl>
        <div class="rounded-xl border p-3">
            <p class="text-xs font-semibold">Academic history</p>
            <ol class="mt-2 space-y-2 text-xs">
                <li class="flex items-center gap-2"><span class="size-2 rounded-full bg-primary"></span>2026–27 · Class 5-A <span class="ml-auto text-muted-foreground">Current</span></li>
                <li class="flex items-center gap-2"><span class="size-2 rounded-full bg-muted-foreground/40"></span>2025–26 · Class 4-A <span class="ml-auto text-muted-foreground">Promoted · 2nd position</span></li>
            </ol>
        </div>
    </div>
</x-public.browser-frame>
