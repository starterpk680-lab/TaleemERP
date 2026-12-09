@php
    $rows = [
        ['Ahmed Raza', '5-A', 2500, 2500, 'Paid'],
        ['Fatima Noor', '5-A', 3000, 1500, 'Partial'],
        ['Usman Tariq', '5-A', 2000, 0, 'Unpaid'],
        ['Maryam Ali', '5-A', 2200, 2200, 'Paid'],
    ];
    $tone = ['Paid' => 'bg-success/10 text-success', 'Partial' => 'bg-accent/15 text-amber-700 dark:text-accent', 'Unpaid' => 'bg-destructive/10 text-destructive'];
@endphp
<div class="relative">
    <x-public.browser-frame label="Fees · December 2026 · Class 5-A">
        <div class="p-4 sm:p-5">
            <div class="mb-3 grid grid-cols-3 gap-2 text-center">
                <div class="rounded-xl bg-success/10 p-2.5"><p class="text-[10px] text-muted-foreground">Collected</p><p class="font-heading text-sm font-bold text-success sm:text-base">Rs 6,200</p></div>
                <div class="rounded-xl bg-accent/15 p-2.5"><p class="text-[10px] text-muted-foreground">Remaining</p><p class="font-heading text-sm font-bold text-amber-700 sm:text-base dark:text-accent">Rs 3,500</p></div>
                <div class="rounded-xl bg-muted p-2.5"><p class="text-[10px] text-muted-foreground">Students</p><p class="font-heading text-sm font-bold sm:text-base">4</p></div>
            </div>
            <div class="overflow-hidden rounded-xl border">
                <table class="w-full text-left text-xs sm:text-sm">
                    <thead class="bg-muted/60 text-[11px] text-muted-foreground"><tr><th class="px-3 py-2 font-medium">Student</th><th class="px-3 py-2 text-right font-medium">Fee</th><th class="hidden px-3 py-2 text-right font-medium sm:table-cell">Paid</th><th class="px-3 py-2 font-medium">Status</th></tr></thead>
                    <tbody class="divide-y">
                        @foreach ($rows as [$name, $class, $fee, $paid, $status])
                            <tr class="bg-card"><td class="px-3 py-2.5 font-medium">{{ $name }}</td><td class="px-3 py-2.5 text-right tabular-nums">Rs {{ number_format($fee) }}</td><td class="hidden px-3 py-2.5 text-right tabular-nums sm:table-cell">Rs {{ number_format($paid) }}</td><td class="px-3 py-2.5"><span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $tone[$status] }}">{{ $status }}</span></td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-3 flex items-center gap-1.5 text-[11px] text-muted-foreground"><x-icon name="percent" class="size-3.5" /> Each student has their own monthly fee — the same class can have different amounts.</p>
        </div>
    </x-public.browser-frame>
    <div class="mk-float absolute right-4 -bottom-20 hidden w-56 rounded-2xl border bg-card p-3.5 shadow-xl sm:block lg:-right-6">
        <div class="flex items-center gap-2"><span class="flex size-8 items-center justify-center rounded-lg bg-success/10 text-success"><x-icon name="receipt" class="size-4" /></span><div><p class="text-xs font-semibold">Receipt RCP-00412</p><p class="text-[10px] text-muted-foreground">Fatima Noor · Dec 2026</p></div></div>
        <div class="mt-3 space-y-1 text-[11px]"><div class="flex justify-between"><span class="text-muted-foreground">Paid</span><span class="font-medium tabular-nums">Rs 1,500</span></div><div class="flex justify-between"><span class="text-muted-foreground">Remaining</span><span class="font-medium tabular-nums text-amber-700 dark:text-accent">Rs 1,500</span></div></div>
    </div>
</div>
