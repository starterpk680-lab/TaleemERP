@php $marks = [['English', 75, 68], ['Urdu', 75, 71], ['Mathematics', 100, 94], ['Science', 75, 66], ['Islamiat', 50, 47]]; @endphp
<div class="relative">
    <x-public.browser-frame label="Exams · Mid-Term 2026 · Report card">
        <div class="p-4 sm:p-5">
            <div class="flex items-start justify-between gap-3 border-b pb-3">
                <div><p class="font-heading text-base font-semibold">Mid-Term Examination 2026</p><p class="text-xs text-muted-foreground">Ahmed Raza · Class 5-A · Roll no. 12</p></div>
                <span class="rounded-lg bg-primary/10 px-2.5 py-1 text-center"><span class="block text-[10px] text-muted-foreground">Position</span><span class="font-heading text-lg font-bold text-primary">2nd</span></span>
            </div>
            <table class="mt-3 w-full text-xs sm:text-sm">
                <thead class="text-[11px] text-muted-foreground"><tr><th class="py-1.5 text-left font-medium">Subject</th><th class="py-1.5 text-right font-medium">Total</th><th class="py-1.5 text-right font-medium">Obtained</th><th class="w-24 py-1.5 sm:w-32"></th></tr></thead>
                <tbody>
                    @foreach ($marks as [$s, $t, $o])
                        <tr class="border-t"><td class="py-2 font-medium">{{ $s }}</td><td class="py-2 text-right tabular-nums text-muted-foreground">{{ $t }}</td><td class="py-2 text-right font-semibold tabular-nums">{{ $o }}</td><td class="py-2 pl-3"><div class="h-1.5 rounded-full bg-muted"><div class="mk-grow h-1.5 rounded-full bg-primary" style="--w: {{ round($o / $t * 100) }}%"></div></div></td></tr>
                    @endforeach
                </tbody>
            </table>
            <div class="mt-3 grid grid-cols-3 gap-2 text-center text-xs">
                <div class="rounded-xl bg-muted p-2"><p class="text-muted-foreground">Total</p><p class="font-semibold">346 / 375</p></div>
                <div class="rounded-xl bg-muted p-2"><p class="text-muted-foreground">Percentage</p><p class="font-semibold">92.3%</p></div>
                <div class="rounded-xl bg-success/10 p-2"><p class="text-muted-foreground">Grade</p><p class="font-semibold text-success">A+</p></div>
            </div>
        </div>
    </x-public.browser-frame>
    <div class="mk-float absolute -top-20 -left-3 hidden w-60 rounded-2xl border bg-card p-3.5 shadow-xl sm:block lg:-left-10" style="--fd: 1.2s">
        <p class="flex items-center gap-1.5 text-xs font-semibold"><x-icon name="languages" class="size-4 text-primary" /> Question paper · Q3</p>
        <p class="mt-2 text-[11px]">Write a short note on the water cycle. <span class="text-muted-foreground">(5)</span></p>
        <p dir="rtl" class="mt-1.5 text-right text-[12px] leading-loose text-muted-foreground">آبی چکر پر مختصر نوٹ لکھیں۔</p>
    </div>
</div>
