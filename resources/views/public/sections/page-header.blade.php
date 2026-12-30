<section class="relative overflow-hidden pt-32 pb-14 sm:pt-36 lg:pt-40 lg:pb-20">
    <div class="mk-hero-bg pointer-events-none absolute inset-0" aria-hidden="true"></div>
    <div class="relative mx-auto max-w-4xl px-5 text-center sm:px-8">
        @if ($s['eyebrow'])<p class="reveal mk-eyebrow justify-center">{{ $s['eyebrow'] }}</p>@endif
        <h1 class="reveal mt-3 font-heading text-[2.2rem] leading-[1.08] font-bold tracking-tight text-balance sm:text-5xl lg:text-[3.25rem]" style="--rd: .05s">{{ $s['title'] }}</h1>
        @if ($s['text'])<p class="reveal mx-auto mt-5 max-w-2xl text-base leading-relaxed text-muted-foreground text-pretty sm:text-lg" style="--rd: .1s">{{ $s['text'] }}</p>@endif
        @if (($s['primary']['label'] && $s['primary']['url']) || ($s['secondary']['label'] && $s['secondary']['url']))
            <div class="reveal mt-8 flex flex-col justify-center gap-3 sm:flex-row" style="--rd: .15s">
                @if ($s['primary']['label'] && $s['primary']['url'])<x-public.button :href="$s['primary']['url']" size="lg" icon="arrow-right" class="group">{{ $s['primary']['label'] }}</x-public.button>@endif
                @if ($s['secondary']['label'] && $s['secondary']['url'])<x-public.button :href="$s['secondary']['url']" variant="secondary" size="lg">{{ $s['secondary']['label'] }}</x-public.button>@endif
            </div>
        @endif
    </div>
</section>
