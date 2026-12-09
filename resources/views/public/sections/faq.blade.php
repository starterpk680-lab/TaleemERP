<section id="faq" class="scroll-mt-20 border-t bg-card/40 py-20 lg:py-28" aria-labelledby="faq-title">
    <div class="mx-auto grid max-w-7xl gap-12 px-5 sm:px-8 lg:grid-cols-[0.8fr_1.2fr] lg:gap-16">
        <div class="reveal lg:sticky lg:top-28 lg:self-start">
            <p class="mk-eyebrow">FAQ</p>
            <h2 id="faq-title" class="mt-3 font-heading text-3xl leading-[1.15] font-bold tracking-tight sm:text-4xl">Frequently asked questions</h2>
            <p class="mt-4 leading-relaxed text-muted-foreground">Answers to what school owners and administrators usually ask before getting started.</p>
            <div class="mt-7 hidden rounded-2xl border bg-background p-5 lg:block">
                <p class="flex items-center gap-2 font-semibold"><x-icon name="circle-question-mark" class="size-5 text-primary" /> Still have a question?</p>
                <p class="mt-2 text-sm text-muted-foreground">Reach out and we'll explain how TaleemERP would work for your institution.</p>
                <a href="#get-started" class="mt-3 inline-flex items-center gap-1.5 text-sm font-medium text-primary hover:underline">Contact us <x-icon name="arrow-right" class="size-4" /></a>
            </div>
        </div>
        <div class="space-y-3" data-accordion>
            @foreach ($content['faqs'] as $i => $f)
                <div class="reveal mk-faq rounded-2xl border bg-background transition-colors" style="--rd: {{ min($i, 4) * 0.03 }}s">
                    <h3>
                        <button type="button" id="faq-q{{ $i }}" aria-controls="faq-a{{ $i }}" aria-expanded="{{ $i === 0 ? 'true' : 'false' }}" class="flex w-full items-center justify-between gap-4 p-5 text-left font-heading font-semibold">
                            {{ $f['q'] }}
                            <span class="mk-faq-icon flex size-7 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground transition-all duration-300"><x-icon name="chevron-down" class="size-4" /></span>
                        </button>
                    </h3>
                    <div id="faq-a{{ $i }}" role="region" aria-labelledby="faq-q{{ $i }}" class="mk-collapse {{ $i === 0 ? 'is-open' : '' }}">
                        <div class="overflow-hidden"><p class="px-5 pb-5 leading-relaxed text-muted-foreground">{{ $f['a'] }}</p></div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>
