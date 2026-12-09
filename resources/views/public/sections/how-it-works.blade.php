<section id="how-it-works" class="relative scroll-mt-20 overflow-hidden border-y bg-sidebar py-20 text-sidebar-foreground lg:py-28">
    <div class="bg-grid pointer-events-none absolute inset-0 opacity-[0.06]" aria-hidden="true"></div>
    <div class="pointer-events-none absolute -top-40 left-1/4 size-[30rem] rounded-full bg-primary/25 blur-[120px]" aria-hidden="true"></div>
    <div class="relative mx-auto max-w-7xl px-5 sm:px-8">
        <div class="reveal mx-auto max-w-3xl text-center">
            <p class="mk-eyebrow justify-center !text-accent">How it works</p>
            <h2 class="mt-3 font-heading text-3xl leading-[1.15] font-bold tracking-tight text-white text-balance sm:text-4xl lg:text-[2.75rem]">Get your institution organised in a few simple steps</h2>
            <p class="mt-4 text-base text-sidebar-foreground/80 sm:text-lg">Every institution is reviewed personally, so you get a properly configured account from the first day.</p>
        </div>

        <ol class="mk-steps relative mt-14 grid gap-8 lg:grid-cols-4 lg:gap-6">
            @foreach ($content['steps'] as $i => $step)
                <li class="reveal relative flex gap-5 lg:flex-col lg:gap-0" style="--rd: {{ $i * 0.08 }}s">
                    <div class="relative flex flex-col items-center lg:flex-row lg:items-center">
                        <span class="relative z-10 flex size-14 shrink-0 items-center justify-center rounded-2xl bg-white/10 text-white ring-1 ring-white/15 backdrop-blur">
                            <x-icon :name="$step['icon']" class="size-6" />
                            <span class="absolute -top-2 -right-2 flex size-6 items-center justify-center rounded-full bg-accent text-xs font-bold text-slate-900">{{ $i + 1 }}</span>
                        </span>
                        @if (! $loop->last)
                            <span class="mk-step-line absolute top-14 bottom-[-2rem] left-1/2 w-px -translate-x-1/2 bg-gradient-to-b from-white/30 to-white/5 lg:static lg:mx-4 lg:h-px lg:w-auto lg:flex-1 lg:translate-x-0 lg:bg-gradient-to-r" aria-hidden="true"></span>
                        @endif
                    </div>
                    <div class="pb-2 lg:mt-6 lg:pr-4">
                        <h3 class="font-heading text-lg font-semibold text-white">{{ $step['title'] }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-sidebar-foreground/80">{{ $step['text'] }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
</section>
