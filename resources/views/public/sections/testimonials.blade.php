<section class="py-20 lg:py-28" aria-labelledby="testimonials-{{ $sid }}">
    <div class="mx-auto max-w-7xl px-5 sm:px-8">
        @if ($s['title'])<x-public.section-heading :eyebrow="$s['eyebrow']" :title="$s['title']" :id="'testimonials-'.$sid">{{ $s['text'] }}</x-public.section-heading>@endif
        <div class="mt-14 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($s['items'] as $i => $t)
                <figure class="reveal mk-card flex flex-col rounded-3xl border bg-card p-7" style="--rd: {{ ($i % 3) * 0.06 }}s">
                    <x-icon name="quote" class="size-8 text-primary/30" />
                    @if ($t['rating'])
                        <div class="mt-3 flex gap-0.5 text-accent" aria-label="{{ $t['rating'] }} out of 5">
                            @for ($r = 1; $r <= 5; $r++)<x-icon name="star" @class(['size-4', 'fill-current' => $r <= $t['rating'], 'opacity-30' => $r > $t['rating']]) />@endfor
                        </div>
                    @endif
                    <blockquote class="mt-4 flex-1 leading-relaxed">{{ $t['quote'] }}</blockquote>
                    <figcaption class="mt-6 flex items-center gap-3 border-t pt-5">
                        @if ($t['photo'])
                            <img src="{{ $t['photo'] }}" alt="" class="size-11 rounded-full object-cover" loading="lazy">
                        @else
                            <span class="flex size-11 items-center justify-center rounded-full bg-primary/10 font-heading font-semibold text-primary">{{ mb_substr($t['name'], 0, 1) }}</span>
                        @endif
                        <span class="text-sm">
                            <span class="block font-semibold">{{ $t['name'] }}</span>
                            <span class="block text-muted-foreground">{{ collect([$t['role'], $t['institution'], $t['city']])->filter()->join(' · ') }}</span>
                        </span>
                    </figcaption>
                </figure>
            @endforeach
        </div>
    </div>
</section>
