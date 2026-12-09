<section id="faq" class="scroll-mt-20 border-t bg-card/40 py-20 lg:py-28" aria-labelledby="faq-{{ $sid }}">
    <div @class(['mx-auto grid max-w-7xl gap-12 px-5 sm:px-8 lg:gap-16', 'lg:grid-cols-[0.8fr_1.2fr]' => $s['title'] || $s['show_contact']])>
        @if ($s['title'] || $s['show_contact'])
            <div class="reveal lg:sticky lg:top-28 lg:self-start">
                @if ($s['eyebrow'])<p class="mk-eyebrow">{{ $s['eyebrow'] }}</p>@endif
                @if ($s['title'])<h2 id="faq-{{ $sid }}" class="mt-3 font-heading text-3xl leading-[1.15] font-bold tracking-tight sm:text-4xl">{{ $s['title'] }}</h2>@endif
                @if ($s['text'])<p class="mt-4 leading-relaxed text-muted-foreground">{{ $s['text'] }}</p>@endif
                @if ($s['show_contact'])
                    <div @class(['rounded-2xl border bg-background p-5', 'mt-7' => $s['title']])>
                        <p class="flex items-center gap-2 font-semibold"><x-icon name="circle-question-mark" class="size-5 text-primary" /> Still have a question?</p>
                        <p class="mt-2 text-sm text-muted-foreground">Reach out and we'll explain how TaleemERP would work for your institution.</p>
                        <a href="/contact" class="mt-3 inline-flex items-center gap-1.5 text-sm font-medium text-primary hover:underline">Contact us <x-icon name="arrow-right" class="size-4" /></a>
                    </div>
                @endif
            </div>
        @endif
        <div class="space-y-10">
            @foreach ($s['groups'] as $category => $faqs)
                <div>
                    @if ($category !== '' && count($s['groups']) > 1)<h3 class="reveal mb-4 font-heading text-xl font-semibold">{{ $category }}</h3>@endif
                    <div class="space-y-3" data-accordion>
                        @foreach ($faqs as $i => $f)
                            @php $fid = $sid.'-'.$loop->parent->index.'-'.$i; $open = $loop->parent->first && $i === 0; @endphp
                            <div class="reveal mk-faq rounded-2xl border bg-background transition-colors" style="--rd: {{ min($i, 4) * 0.03 }}s">
                                <h4>
                                    <button type="button" id="faq-q{{ $fid }}" aria-controls="faq-a{{ $fid }}" aria-expanded="{{ $open ? 'true' : 'false' }}" class="flex w-full items-center justify-between gap-4 p-5 text-left font-heading font-semibold">
                                        {{ $f['q'] }}
                                        <span class="mk-faq-icon flex size-7 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground transition-all duration-300"><x-icon name="chevron-down" class="size-4" /></span>
                                    </button>
                                </h4>
                                <div id="faq-a{{ $fid }}" role="region" aria-labelledby="faq-q{{ $fid }}" class="mk-collapse {{ $open ? 'is-open' : '' }}">
                                    <div class="overflow-hidden"><p class="px-5 pb-5 leading-relaxed whitespace-pre-line text-muted-foreground">{{ $f['a'] }}</p></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>
@once
    @push('head')
        <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => collect($s['groups'])->flatten(1)->map(fn ($f) => ['@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']]])->values()], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endpush
@endonce
