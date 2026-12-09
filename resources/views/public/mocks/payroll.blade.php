@php $staff = [['Sana Malik', 'Teacher', 35000, 1500, 33500], ['Imran Shah', 'Teacher', 25000, 0, 25000], ['Bilal Ahmed', 'Accountant', 40000, 2000, 38000], ['Nadia Khan', 'Receptionist', 22000, 0, 22000]]; @endphp
<x-public.browser-frame label="Payroll · December 2026 · Main Campus">
    <div class="p-4 sm:p-5">
        <div class="mb-3 flex flex-wrap items-center gap-2">
            @foreach (['Draft', 'Finalised', 'Paid'] as $i => $st)
                <span class="flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-medium {{ $i < 2 ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground' }}">
                    @if ($i < 2)<x-icon name="check" class="size-3" />@else<span class="size-1.5 rounded-full bg-muted-foreground/50"></span>@endif {{ $st }}
                </span>
                @if ($i < 2)<span class="h-px w-4 bg-border"></span>@endif
            @endforeach
            <span class="ml-auto text-xs text-muted-foreground">Net payable <b class="text-foreground">Rs 1,18,500</b></span>
        </div>
        <div class="overflow-hidden rounded-xl border">
            <table class="w-full text-left text-xs sm:text-sm">
                <thead class="bg-muted/60 text-[11px] text-muted-foreground"><tr><th class="px-3 py-2 font-medium">Employee</th><th class="hidden px-3 py-2 text-right font-medium sm:table-cell">Basic</th><th class="hidden px-3 py-2 text-right font-medium md:table-cell">Deductions</th><th class="px-3 py-2 text-right font-medium">Net</th></tr></thead>
                <tbody class="divide-y">
                    @foreach ($staff as [$n, $d, $b, $ded, $net])
                        <tr class="bg-card"><td class="px-3 py-2.5"><span class="block font-medium">{{ $n }}</span><span class="text-[11px] text-muted-foreground">{{ $d }}</span></td><td class="hidden px-3 py-2.5 text-right tabular-nums sm:table-cell">Rs {{ number_format($b) }}</td><td class="hidden px-3 py-2.5 text-right tabular-nums text-destructive md:table-cell">{{ $ded ? '− Rs '.number_format($ded) : '—' }}</td><td class="px-3 py-2.5 text-right font-semibold tabular-nums">Rs {{ number_format($net) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-3 flex items-center gap-1.5 text-[11px] text-muted-foreground"><x-icon name="clock" class="size-3.5" /> Sana Malik · salary changed from Rs 32,000 to Rs 35,000 on 1 Sep 2026 — "Annual increment"</p>
    </div>
</x-public.browser-frame>
