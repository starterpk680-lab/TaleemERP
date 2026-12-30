<section id="features" class="scroll-mt-20 py-20 lg:py-28">
    <div class="mx-auto max-w-7xl px-5 sm:px-8">
        @if ($s['title'])<x-public.section-heading :eyebrow="$s['eyebrow']" :title="$s['title']">{{ $s['text'] }}</x-public.section-heading>@endif

        <div @class(['grid gap-4 sm:grid-cols-2 lg:grid-cols-3', 'mt-14' => $s['title']])>
            @foreach ($s['items'] as $i => $f)
                <article class="reveal mk-card group relative overflow-hidden rounded-2xl border bg-card p-6" style="--rd: {{ ($i % 3) * 0.05 }}s">
                    <div class="mk-card-glow pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-300 group-hover:opacity-100" aria-hidden="true"></div>
                    <div class="relative">
                        <span class="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary ring-1 ring-primary/15 transition-all duration-300 group-hover:scale-105 group-hover:bg-primary group-hover:text-primary-foreground"><x-icon :name="$f['icon']" class="size-6" /></span>
                        <h3 class="mt-5 font-heading text-lg font-semibold">{{ $f['title'] }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ $f['text'] }}</p>
                        @if ($f['points'])
                            <ul class="mt-4 space-y-1.5 border-t pt-4 text-sm">
                                @foreach ($f['points'] as $pt)
                                    <li class="flex items-center gap-2"><x-icon name="check" class="size-4 shrink-0 text-primary" stroke-width="2.25" /> {{ $pt }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>

        @if ($s['button']['label'] && $s['button']['url'])
            <div class="reveal mt-10 text-center">
                <x-public.button :href="$s['button']['url']" variant="secondary" icon="arrow-right" class="group">{{ $s['button']['label'] }}</x-public.button>
            </div>
        @endif
    </div>
</section>
