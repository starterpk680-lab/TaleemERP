<section id="solutions" class="scroll-mt-20 py-20 lg:py-28">
    <div class="mx-auto max-w-7xl px-5 sm:px-8">
        <x-public.section-heading eyebrow="Solutions" title="Designed for the way educational institutions work">
            A primary school, a subject academy and a two-room tuition centre all work differently. TaleemERP adapts to each — without turning into a complicated enterprise system.
        </x-public.section-heading>

        <div class="mt-12" data-tabs>
            <div class="reveal mx-auto grid max-w-full grid-cols-2 gap-1 rounded-2xl border bg-card p-1.5 sm:flex sm:w-fit" role="tablist" aria-label="Institution types">
                @foreach ($content['solutions'] as $i => $s)
                    <button type="button" role="tab" id="tab-{{ $s['id'] }}" aria-controls="{{ $s['id'] }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? '0' : '-1' }}" class="mk-tab flex shrink-0 items-center justify-center gap-2 rounded-xl px-3 py-2.5 sm:px-4 text-sm font-medium whitespace-nowrap">
                        <x-icon :name="$s['icon']" class="size-4" /> {{ $s['title'] }}
                    </button>
                @endforeach
            </div>

            <div class="mt-8">
                @foreach ($content['solutions'] as $i => $s)
                    <div id="{{ $s['id'] }}" role="tabpanel" aria-labelledby="tab-{{ $s['id'] }}" class="mk-panel scroll-mt-28 {{ $i === 0 ? '' : 'mk-panel-hidden' }}" data-panel>
                        <div class="grid gap-6 overflow-hidden rounded-3xl border bg-card p-6 sm:p-8 lg:grid-cols-[1.2fr_1fr] lg:gap-10 lg:p-10">
                            <div>
                                <span class="flex size-14 items-center justify-center rounded-2xl bg-primary text-primary-foreground shadow-lg shadow-primary/25"><x-icon :name="$s['icon']" class="size-7" /></span>
                                <h3 class="mt-6 font-heading text-2xl font-bold sm:text-3xl">TaleemERP for {{ strtolower($s['title']) }}</h3>
                                <p class="mt-2 font-medium text-primary">{{ $s['lead'] }}</p>
                                <p class="mt-4 leading-relaxed text-muted-foreground">{{ $s['text'] }}</p>
                            </div>
                            <div class="rounded-2xl bg-muted/60 p-5 sm:p-6">
                                <p class="text-sm font-semibold">Most useful for {{ strtolower($s['title']) }}</p>
                                <ul class="mt-4 grid gap-3">
                                    @foreach ($s['points'] as $pt)
                                        <li class="flex items-center gap-3 rounded-xl bg-card p-3 text-sm font-medium shadow-sm"><span class="flex size-7 items-center justify-center rounded-lg bg-primary/10 text-primary"><x-icon name="check" class="size-4" stroke-width="2.25" /></span>{{ $pt }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</section>
