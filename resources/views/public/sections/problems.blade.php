<section id="about" class="relative scroll-mt-24 border-y bg-card/50 py-20 lg:py-28">
    <div class="mx-auto max-w-7xl px-5 sm:px-8">
        <div class="grid gap-12 lg:grid-cols-[0.9fr_1.1fr] lg:gap-16">
            <div class="reveal lg:sticky lg:top-28 lg:self-start">
                <p class="mk-eyebrow">Why TaleemERP exists</p>
                <h2 class="mt-3 font-heading text-3xl leading-[1.15] font-bold tracking-tight text-balance sm:text-4xl lg:text-[2.75rem]">Less paperwork. Better organisation. Smarter school management.</h2>
                <p class="mt-5 text-base leading-relaxed text-muted-foreground sm:text-lg">Most small schools and academies in Pakistan run on dedicated people, a few registers and a lot of spreadsheets. It works — until the institution grows, a register goes missing, or someone asks how much fee is still outstanding.</p>
                <p class="mt-4 text-base leading-relaxed text-muted-foreground">TaleemERP was built to bring those everyday tasks together. Information is entered once and used everywhere: a student admitted today appears in attendance, fee collection and examinations without being typed again.</p>
                <div class="mt-7 rounded-2xl border bg-background p-5">
                    <p class="flex items-center gap-2 font-semibold"><x-icon name="heart-handshake" class="size-5 text-primary" /> Built for smaller institutions</p>
                    <p class="mt-2 text-sm leading-relaxed text-muted-foreground">No expensive enterprise features you will never use. Start with the essentials and switch on more as you need them.</p>
                </div>
            </div>
            <div>
                <p class="reveal mb-5 text-sm font-semibold tracking-wide text-muted-foreground uppercase">Challenges we hear about every day</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($content['problems'] as $i => $p)
                        <div class="reveal mk-card group rounded-2xl border bg-background p-5" style="--rd: {{ ($i % 2) * 0.06 }}s">
                            <span class="flex size-11 items-center justify-center rounded-xl bg-destructive/10 text-destructive transition-colors group-hover:bg-destructive group-hover:text-white"><x-icon :name="$p['icon']" class="size-5" /></span>
                            <h3 class="mt-4 font-heading text-[1.05rem] font-semibold">{{ $p['title'] }}</h3>
                            <p class="mt-1.5 text-sm leading-relaxed text-muted-foreground">{{ $p['text'] }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="reveal mt-4 flex items-start gap-4 rounded-2xl bg-gradient-to-br from-primary to-[color-mix(in_oklab,var(--primary)_70%,var(--secondary))] p-6 text-primary-foreground shadow-lg shadow-primary/20">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-white/15"><x-icon name="layout-dashboard" class="size-5" /></span>
                    <div>
                        <p class="font-heading text-lg font-semibold">One organised platform instead</p>
                        <p class="mt-1 text-sm leading-relaxed opacity-90">Students, attendance, fees, exams, staff and payroll live in one connected system — with reports that are always up to date and permissions that keep each person to their own work.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
