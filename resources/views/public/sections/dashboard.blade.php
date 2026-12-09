<section id="dashboard-preview" class="relative overflow-hidden border-y bg-card/40 py-20 lg:py-28" aria-labelledby="dashboard-title">
    <div class="mk-hero-bg pointer-events-none absolute inset-0 opacity-60" aria-hidden="true"></div>
    <div class="relative mx-auto max-w-7xl px-5 sm:px-8">
        <x-public.section-heading eyebrow="Reports & analytics" title="One dashboard. Complete control." id="dashboard-title">
            Enrolment, attendance and fee collection are calculated from your everyday records, so the figures are always current. Switch any report between a chart and a table, filter it, and export it when you need to share it.
        </x-public.section-heading>
        <div class="reveal relative mt-14" style="--rd: .1s">
            <div class="pointer-events-none absolute -inset-x-10 -inset-y-6 rounded-[3rem] bg-gradient-to-r from-primary/15 via-secondary/10 to-primary/15 blur-3xl" aria-hidden="true"></div>
            <div class="relative">@include('public.mocks.full-dashboard')</div>
        </div>
        <div class="reveal mt-10 grid gap-4 text-sm sm:grid-cols-3">
            @foreach ([['file-spreadsheet', 'Export anywhere', 'PDF for printing, Excel and CSV for your own analysis.'], ['search', 'Filter what matters', 'By date range, class, section or branch.'], ['printer', 'Print-ready', 'Registers, defaulter lists and summaries formatted for paper.']] as [$i, $t, $d])
                <div class="flex gap-3 rounded-2xl border bg-card p-4"><x-icon :name="$i" class="size-5 shrink-0 text-primary" /><div><p class="font-semibold">{{ $t }}</p><p class="mt-0.5 text-muted-foreground">{{ $d }}</p></div></div>
            @endforeach
        </div>
    </div>
</section>
