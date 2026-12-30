<section class="py-20 lg:py-28" aria-labelledby="why-{{ $sid }}">
    <div class="mx-auto max-w-7xl px-5 sm:px-8">
        @if ($s['title'])<x-public.section-heading :eyebrow="$s['eyebrow']" :title="$s['title']" :id="'why-'.$sid">{{ $s['text'] }}</x-public.section-heading>@endif
        <div class="mt-14 grid gap-px overflow-hidden rounded-3xl border bg-border sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($s['items'] as $i => $r)
                <div class="reveal group bg-card p-6 transition-colors duration-300 hover:bg-muted/40 sm:p-7" style="--rd: {{ ($i % 4) * 0.05 }}s">
                    <span class="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary transition-transform duration-300 group-hover:-translate-y-0.5"><x-icon :name="$r['icon']" class="size-5" /></span>
                    <h3 class="mt-5 font-heading font-semibold">{{ $r['title'] }}</h3>
                    <p class="mt-1.5 text-sm leading-relaxed text-muted-foreground">{{ $r['text'] }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>
