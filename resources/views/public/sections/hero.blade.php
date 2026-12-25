<section id="top" class="relative overflow-hidden pt-28 pb-16 sm:pt-32 lg:pt-36 lg:pb-24">
    <div class="mk-hero-bg pointer-events-none absolute inset-0" aria-hidden="true"></div>
    <div @class(['relative mx-auto grid max-w-7xl grid-cols-1 items-center gap-12 px-5 sm:px-8 lg:gap-10', 'lg:grid-cols-[1fr_1.12fr]' => $s['visual'] !== 'none', 'lg:items-start' => $s['visual'] === 'app'])>
        <div @class(['min-w-0', 'mx-auto max-w-3xl text-center' => $s['visual'] === 'none'])>
            @if ($s['badge'])
                <p class="reveal inline-flex items-center gap-2 rounded-full border bg-card/80 px-3 py-1.5 text-xs font-medium text-muted-foreground shadow-sm backdrop-blur">
                    <span class="flex size-5 items-center justify-center rounded-full bg-primary/10 text-primary"><x-icon name="sparkles" class="size-3" /></span>
                    {{ $s['badge'] }}
                </p>
            @endif
            <h1 class="reveal mt-6 font-heading text-[2.4rem] leading-[1.06] font-bold tracking-tight text-balance sm:text-5xl lg:text-[3.6rem]" style="--rd: .05s">
                {{ $s['title'] }}
                @if ($s['highlight'])<span class="mk-gradient-text">{{ $s['highlight'] }}</span>@endif
            </h1>
            @if ($s['text'])
                <p class="reveal mt-6 max-w-xl text-base leading-relaxed text-muted-foreground sm:text-lg {{ $s['visual'] === 'none' ? 'mx-auto' : '' }}" style="--rd: .1s">{{ $s['text'] }}</p>
            @endif
            @if ($s['bullets'])
                <ul class="reveal mt-7 grid gap-3 text-[0.95rem] {{ $s['visual'] === 'none' ? 'justify-center' : '' }}" style="--rd: .15s">
                    @foreach ($s['bullets'] as $b)
                        <li class="flex items-center gap-3"><span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground"><x-icon name="check" class="size-3.5" stroke-width="2.5" /></span>{{ $b }}</li>
                    @endforeach
                </ul>
            @endif
            <div class="reveal mt-9 flex flex-col gap-3 sm:flex-row {{ $s['visual'] === 'none' ? 'justify-center' : '' }}" style="--rd: .2s">
                @if ($s['primary']['label'] && $s['primary']['url'])<x-public.button :href="$s['primary']['url']" size="lg" icon="arrow-right" class="group">{{ $s['primary']['label'] }}</x-public.button>@endif
                @if ($s['secondary']['label'] && $s['secondary']['url'])<x-public.button :href="$s['secondary']['url']" variant="secondary" size="lg">{{ $s['secondary']['label'] }}</x-public.button>@endif
            </div>
            @if ($s['show_signin'])
                <p class="reveal mt-5 text-sm text-muted-foreground" style="--rd: .25s">Already using TaleemERP? <a href="{{ route('login') }}" class="font-medium text-primary hover:underline">Sign in</a></p>
            @endif
        </div>

        @if ($s['visual'] !== 'none')
            <div class="reveal relative min-w-0 lg:pl-4" style="--rd: .15s">
                <div class="pointer-events-none absolute -inset-6 rounded-[2.5rem] bg-gradient-to-br from-primary/20 via-transparent to-secondary/20 blur-3xl" aria-hidden="true"></div>
                <div class="relative">
                    @if ($s['visual'] === 'app')
                        @include('public.sections.partials.hero-phones', ['slides' => $s['slides'], 'note' => $s['slides_note']])
                    @elseif ($s['visual'] === 'image' && $s['image_url'])
                        <img src="{{ $s['image_url'] }}" alt="" class="w-full rounded-2xl border shadow-2xl" loading="eager">
                    @else
                        @include('public.mocks.hero-dashboard')
                        <div class="mk-float absolute -bottom-7 -left-4 hidden items-center gap-3 rounded-2xl border bg-card p-3 pr-4 shadow-xl sm:flex lg:-left-10">
                            <span class="flex size-9 items-center justify-center rounded-xl bg-success/10 text-success"><x-icon name="circle-check" class="size-5" /></span>
                            <span><span class="block text-xs font-semibold">Fee received · Rs 2,500</span><span class="block text-[11px] text-muted-foreground">Ahmed Raza · Class 5-A · Receipt printed</span></span>
                        </div>
                        <div class="mk-float absolute -top-6 -right-3 hidden items-center gap-2.5 rounded-2xl border bg-card p-3 pr-4 shadow-xl md:flex" style="--fd: 1.5s">
                            <span class="flex size-9 items-center justify-center rounded-xl bg-primary/10 text-primary"><x-icon name="user-check" class="size-5" /></span>
                            <span><span class="block text-xs font-semibold">Class 7-B attendance</span><span class="block text-[11px] text-muted-foreground">31 present · 2 absent</span></span>
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>

    @if ($s['modules'])
        <div class="relative mx-auto mt-16 max-w-7xl px-5 sm:px-8 lg:mt-24">
            <ul class="reveal grid grid-cols-2 gap-x-6 gap-y-4 rounded-2xl border bg-card/70 p-5 text-sm backdrop-blur sm:grid-cols-3 lg:grid-cols-6">
                @foreach ($s['modules'] as $m)
                    <li class="flex items-center gap-2.5 font-medium text-muted-foreground"><x-icon :name="$m['icon']" class="size-5 text-primary" /> {{ $m['label'] }}</li>
                @endforeach
            </ul>
        </div>
    @endif
</section>
