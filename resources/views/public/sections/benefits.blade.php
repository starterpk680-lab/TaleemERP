<section class="py-20 lg:py-28" aria-labelledby="benefits-title">
    <div class="mx-auto max-w-7xl px-5 sm:px-8">
        <div class="grid gap-12 lg:grid-cols-[1fr_1.35fr] lg:gap-16">
            <div class="reveal lg:sticky lg:top-28 lg:self-start">
                <p class="mk-eyebrow">Benefits</p>
                <h2 id="benefits-title" class="mt-3 font-heading text-3xl leading-[1.15] font-bold tracking-tight text-balance sm:text-4xl">What changes when everything is in one place</h2>
                <p class="mt-5 leading-relaxed text-muted-foreground sm:text-lg">The value is not in having more software. It is in the hours your administrator gets back, the fees that no longer slip through, and the answers you can find without opening a single register.</p>

                <div class="mt-8 rounded-2xl border bg-card p-5 shadow-sm">
                    <div class="flex items-center justify-between text-sm"><span class="font-semibold">Fee status · December</span><span class="rounded-full bg-accent/15 px-2 py-0.5 text-[10px] font-semibold text-amber-700 uppercase dark:text-accent">Sample</span></div>
                    <div class="mt-4 space-y-3 text-sm">
                        @foreach ([['Paid in full', 78, 'bg-success'], ['Partly paid', 12, 'bg-accent'], ['Not yet paid', 10, 'bg-destructive']] as [$l, $p, $c])
                            <div><div class="mb-1 flex justify-between"><span class="text-muted-foreground">{{ $l }}</span><span class="font-medium tabular-nums">{{ $p }}%</span></div><div class="h-2 rounded-full bg-muted"><div class="mk-grow h-2 rounded-full {{ $c }}" style="--w: {{ $p }}%"></div></div></div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ($content['benefits'] as $i => $b)
                    <div class="reveal mk-card group flex gap-4 rounded-2xl border bg-card p-5" style="--rd: {{ ($i % 2) * 0.05 }}s">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-secondary/10 text-secondary transition-colors group-hover:bg-secondary group-hover:text-secondary-foreground"><x-icon :name="$b['icon']" class="size-5" /></span>
                        <div>
                            <h3 class="font-heading font-semibold">{{ $b['title'] }}</h3>
                            <p class="mt-1 text-sm leading-relaxed text-muted-foreground">{{ $b['text'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</section>
