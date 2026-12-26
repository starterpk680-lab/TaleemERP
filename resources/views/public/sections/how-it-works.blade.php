@php $dark = $s['style'] === 'dark'; @endphp
<section id="how-it-works" @class(['relative scroll-mt-20 overflow-hidden py-20 lg:py-28', 'border-y bg-sidebar text-sidebar-foreground' => $dark])>
    @if ($dark)
        <div class="bg-grid pointer-events-none absolute inset-0 opacity-[0.06]" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -top-40 left-1/4 size-[30rem] rounded-full bg-primary/25 blur-[120px]" aria-hidden="true"></div>
    @endif
    <div class="relative mx-auto max-w-7xl px-5 sm:px-8">
        @if ($s['title'])
            <div class="reveal mx-auto max-w-3xl text-center">
                @if ($s['eyebrow'])<p @class(['mk-eyebrow justify-center', '!text-accent' => $dark])>{{ $s['eyebrow'] }}</p>@endif
                <h2 @class(['mt-3 font-heading text-3xl leading-[1.15] font-bold tracking-tight text-balance sm:text-4xl lg:text-[2.75rem]', 'text-white' => $dark])>{{ $s['title'] }}</h2>
                @if ($s['text'])<p @class(['mt-4 text-base sm:text-lg', 'text-sidebar-foreground/80' => $dark, 'text-muted-foreground' => ! $dark])>{{ $s['text'] }}</p>@endif
            </div>
        @endif

        <ol class="mk-steps relative mt-14 grid gap-8 {{ [1 => 'lg:grid-cols-1', 2 => 'lg:grid-cols-2', 3 => 'lg:grid-cols-3', 4 => 'lg:grid-cols-4'][max(1, min(4, count($s['items'])))] }} lg:gap-6">
            @foreach ($s['items'] as $i => $step)
                <li class="reveal relative flex gap-5 lg:flex-col lg:gap-0" style="--rd: {{ $i * 0.08 }}s">
                    <div class="relative flex flex-col items-center lg:flex-row lg:items-center">
                        <span @class(['relative z-10 flex size-14 shrink-0 items-center justify-center rounded-2xl', 'bg-white/10 text-white ring-1 ring-white/15 backdrop-blur' => $dark, 'bg-primary/10 text-primary ring-1 ring-primary/20' => ! $dark])>
                            <x-icon :name="$step['icon']" class="size-6" />
                            <span class="absolute -top-2 -right-2 flex size-6 items-center justify-center rounded-full bg-accent text-xs font-bold text-slate-900">{{ $i + 1 }}</span>
                        </span>
                        @if (! $loop->last)
                            <span @class(['mk-step-line absolute top-14 bottom-[-2rem] left-1/2 w-px -translate-x-1/2 lg:static lg:mx-4 lg:h-px lg:w-auto lg:flex-1 lg:translate-x-0 lg:bg-gradient-to-r', 'bg-gradient-to-b from-white/30 to-white/5' => $dark, 'bg-gradient-to-b from-primary/40 to-primary/5' => ! $dark]) aria-hidden="true"></span>
                        @endif
                    </div>
                    <div class="pb-2 lg:mt-6 lg:pr-4">
                        <h3 @class(['font-heading text-lg font-semibold', 'text-white' => $dark])>{{ $step['title'] }}</h3>
                        <p @class(['mt-2 text-sm leading-relaxed', 'text-sidebar-foreground/80' => $dark, 'text-muted-foreground' => ! $dark])>{{ $step['text'] }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
</section>
