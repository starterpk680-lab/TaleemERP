<section class="py-20 lg:py-24">
    <div class="mx-auto grid max-w-7xl grid-cols-1 items-center gap-10 px-5 sm:px-8 lg:grid-cols-2 lg:gap-16">
        <div class="reveal min-w-0 {{ $s['reverse'] ? 'lg:order-2' : '' }}">
            @if ($s['eyebrow'])<p class="mk-eyebrow">{{ $s['eyebrow'] }}</p>@endif
            <h2 class="mt-3 font-heading text-2xl leading-tight font-bold tracking-tight text-balance sm:text-3xl lg:text-[2.4rem]">{{ $s['title'] }}</h2>
            @if ($s['text'])<p class="mt-4 text-base leading-relaxed text-muted-foreground sm:text-[1.05rem]">{{ $s['text'] }}</p>@endif
            @if ($s['points'])
                <ul class="mt-6 grid gap-3">
                    @foreach ($s['points'] as $pt)
                        <li class="flex gap-3 text-[0.95rem]"><span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary"><x-icon name="check" class="size-3.5" stroke-width="2.5" /></span><span>{{ $pt }}</span></li>
                    @endforeach
                </ul>
            @endif
            @if ($s['button']['label'] && $s['button']['url'])
                <div class="mt-8"><x-public.button :href="$s['button']['url']" icon="arrow-right" class="group">{{ $s['button']['label'] }}</x-public.button></div>
            @endif
        </div>
        @if ($s['visual'] !== 'none')
            <div class="reveal min-w-0 {{ $s['reverse'] ? 'lg:order-1' : '' }}" style="--rd: .1s">
                <div class="relative">
                    <div class="pointer-events-none absolute -inset-6 rounded-[2rem] bg-gradient-to-br from-primary/15 to-secondary/10 blur-2xl" aria-hidden="true"></div>
                    <div class="relative">@include('public.partials.visual', ['visual' => $s['visual'], 'imageUrl' => $s['image_url'] ?? null])</div>
                </div>
            </div>
        @endif
    </div>
</section>
