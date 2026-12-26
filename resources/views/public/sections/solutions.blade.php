<section id="solutions" class="scroll-mt-20 py-20 lg:py-28">
    <div class="mx-auto max-w-7xl px-5 sm:px-8">
        @if ($s['title'])<x-public.section-heading :eyebrow="$s['eyebrow']" :title="$s['title']">{{ $s['text'] }}</x-public.section-heading>@endif

        <div class="mt-12" data-tabs>
            <div class="reveal mx-auto grid max-w-full grid-cols-2 gap-1 rounded-2xl border bg-card p-1.5 sm:flex sm:w-fit" role="tablist" aria-label="Institution types">
                @foreach ($s['items'] as $i => $item)
                    @php $pid = $item['anchor'] ?: 'solution-'.$sid.'-'.$i; @endphp
                    <button type="button" role="tab" id="tab-{{ $pid }}" aria-controls="{{ $pid }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? '0' : '-1' }}" class="mk-tab flex shrink-0 items-center justify-center gap-2 rounded-xl px-3 py-2.5 sm:px-4 text-sm font-medium whitespace-nowrap">
                        <x-icon :name="$item['icon']" class="size-4" /> {{ $item['title'] }}
                    </button>
                @endforeach
            </div>

            <div class="mt-8">
                @foreach ($s['items'] as $i => $item)
                    @php $pid = $item['anchor'] ?: 'solution-'.$sid.'-'.$i; @endphp
                    <div id="{{ $pid }}" role="tabpanel" aria-labelledby="tab-{{ $pid }}" class="mk-panel scroll-mt-28 {{ $i === 0 ? '' : 'mk-panel-hidden' }}" data-panel>
                        <div class="grid gap-6 overflow-hidden rounded-3xl border bg-card p-6 sm:p-8 lg:grid-cols-[1.2fr_1fr] lg:gap-10 lg:p-10">
                            <div>
                                <span class="flex size-14 items-center justify-center rounded-2xl bg-primary text-primary-foreground shadow-lg shadow-primary/25"><x-icon :name="$item['icon']" class="size-7" /></span>
                                <h3 class="mt-6 font-heading text-2xl font-bold sm:text-3xl">TaleemERP for {{ strtolower($item['title']) }}</h3>
                                @if ($item['lead'])<p class="mt-2 font-medium text-primary">{{ $item['lead'] }}</p>@endif
                                <p class="mt-4 leading-relaxed text-muted-foreground">{{ $item['text'] }}</p>
                            </div>
                            @if ($item['points'])
                                <div class="rounded-2xl bg-muted/60 p-5 sm:p-6">
                                    <p class="text-sm font-semibold">Most useful for {{ strtolower($item['title']) }}</p>
                                    <ul class="mt-4 grid gap-3">
                                        @foreach ($item['points'] as $pt)
                                            <li class="flex items-center gap-3 rounded-xl bg-card p-3 text-sm font-medium shadow-sm"><span class="flex size-7 items-center justify-center rounded-lg bg-primary/10 text-primary"><x-icon name="check" class="size-4" stroke-width="2.25" /></span>{{ $pt }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</section>
