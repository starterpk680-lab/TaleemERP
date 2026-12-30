<section id="about" class="relative scroll-mt-24 border-y bg-card/50 py-20 lg:py-28">
    <div class="mx-auto max-w-7xl px-5 sm:px-8">
        <div class="grid gap-12 lg:grid-cols-[0.9fr_1.1fr] lg:gap-16">
            <div class="reveal lg:sticky lg:top-28 lg:self-start">
                @if ($s['eyebrow'])<p class="mk-eyebrow">{{ $s['eyebrow'] }}</p>@endif
                <h2 class="mt-3 font-heading text-3xl leading-[1.15] font-bold tracking-tight text-balance sm:text-4xl lg:text-[2.75rem]">{{ $s['title'] }}</h2>
                @if ($s['text'])<p class="mt-5 text-base leading-relaxed text-muted-foreground sm:text-lg">{{ $s['text'] }}</p>@endif
                @if ($s['text2'])<p class="mt-4 text-base leading-relaxed text-muted-foreground">{{ $s['text2'] }}</p>@endif
                @if ($s['callout_title'])
                    <div class="mt-7 rounded-2xl border bg-background p-5">
                        <p class="flex items-center gap-2 font-semibold"><x-icon name="heart-handshake" class="size-5 text-primary" /> {{ $s['callout_title'] }}</p>
                        <p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ $s['callout_text'] }}</p>
                    </div>
                @endif
            </div>
            <div>
                @if ($s['list_title'])<p class="reveal mb-5 text-sm font-semibold tracking-wide text-muted-foreground uppercase">{{ $s['list_title'] }}</p>@endif
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($s['items'] as $i => $p)
                        <div class="reveal mk-card group rounded-2xl border bg-background p-5" style="--rd: {{ ($i % 2) * 0.06 }}s">
                            <span class="flex size-11 items-center justify-center rounded-xl bg-destructive/10 text-destructive transition-colors group-hover:bg-destructive group-hover:text-white"><x-icon :name="$p['icon']" class="size-5" /></span>
                            <h3 class="mt-4 font-heading text-[1.05rem] font-semibold">{{ $p['title'] }}</h3>
                            <p class="mt-1.5 text-sm leading-relaxed text-muted-foreground">{{ $p['text'] }}</p>
                        </div>
                    @endforeach
                </div>
                @if ($s['solution_title'])
                    <div class="reveal mt-4 flex items-start gap-4 rounded-2xl bg-gradient-to-br from-primary to-[color-mix(in_oklab,var(--primary)_70%,var(--secondary))] p-6 text-primary-foreground shadow-lg shadow-primary/20">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-white/15"><x-icon name="layout-dashboard" class="size-5" /></span>
                        <div>
                            <p class="font-heading text-lg font-semibold">{{ $s['solution_title'] }}</p>
                            <p class="mt-1 text-sm leading-relaxed opacity-90">{{ $s['solution_text'] }}</p>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</section>
