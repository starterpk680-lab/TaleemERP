<section class="relative border-y bg-card/40 py-20 lg:py-28" aria-labelledby="showcase-title">
    <div class="mx-auto max-w-7xl px-5 sm:px-8">
        <x-public.section-heading eyebrow="A closer look" title="Built around the work your staff do every day" id="showcase-title">
            Here is how the most-used modules work in practice, and what they replace.
        </x-public.section-heading>

        <div class="mt-16 space-y-24 lg:mt-20 lg:space-y-32">
            @foreach ($content['showcases'] as $i => $s)
                <article id="{{ $s['id'] }}" class="grid scroll-mt-28 grid-cols-1 items-center gap-10 lg:grid-cols-2 lg:gap-16">
                    <div class="reveal min-w-0 {{ $i % 2 ? 'lg:order-2' : '' }}">
                        <p class="mk-eyebrow"><x-icon :name="$s['icon']" class="size-4" /> {{ $s['eyebrow'] }}</p>
                        <h3 class="mt-3 font-heading text-2xl leading-tight font-bold tracking-tight sm:text-3xl lg:text-[2.25rem]">{{ $s['title'] }}</h3>
                        <p class="mt-4 text-base leading-relaxed text-muted-foreground sm:text-[1.05rem]">{{ $s['text'] }}</p>
                        <ul class="mt-6 grid gap-3">
                            @foreach ($s['points'] as $pt)
                                <li class="flex gap-3 text-[0.95rem]"><span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary"><x-icon name="check" class="size-3.5" stroke-width="2.5" /></span><span>{{ $pt }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="reveal min-w-0 {{ $i % 2 ? 'lg:order-1' : '' }}" style="--rd: .1s">
                        <div class="relative">
                            <div class="pointer-events-none absolute -inset-6 rounded-[2rem] bg-gradient-to-br {{ $i % 2 ? 'from-secondary/15 to-primary/10' : 'from-primary/15 to-secondary/10' }} blur-2xl" aria-hidden="true"></div>
                            <div class="relative">@include('public.mocks.'.$s['mock'])</div>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</section>
