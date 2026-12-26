<section id="dashboard-preview" class="relative overflow-hidden border-y bg-card/40 py-20 lg:py-28" aria-labelledby="dashboard-{{ $sid }}">
    <div class="mk-hero-bg pointer-events-none absolute inset-0 opacity-60" aria-hidden="true"></div>
    <div class="relative mx-auto max-w-7xl px-5 sm:px-8">
        @if ($s['title'])<x-public.section-heading :eyebrow="$s['eyebrow']" :title="$s['title']" :id="'dashboard-'.$sid">{{ $s['text'] }}</x-public.section-heading>@endif
        <div class="reveal relative mt-14" style="--rd: .1s">
            <div class="pointer-events-none absolute -inset-x-10 -inset-y-6 rounded-[3rem] bg-gradient-to-r from-primary/15 via-secondary/10 to-primary/15 blur-3xl" aria-hidden="true"></div>
            <div class="relative">
                @if ($s['image_url'] ?? null)
                    <img src="{{ $s['image_url'] }}" alt="TaleemERP dashboard" class="w-full rounded-2xl border bg-card shadow-2xl" loading="lazy">
                @else
                    @include('public.mocks.full-dashboard')
                @endif
            </div>
        </div>
        @if ($s['items'])
            <div class="reveal mt-10 grid gap-4 text-sm sm:grid-cols-3">
                @foreach ($s['items'] as $item)
                    <div class="flex gap-3 rounded-2xl border bg-card p-4"><x-icon :name="$item['icon']" class="size-5 shrink-0 text-primary" /><div><p class="font-semibold">{{ $item['title'] }}</p><p class="mt-0.5 text-muted-foreground">{{ $item['text'] }}</p></div></div>
                @endforeach
            </div>
        @endif
    </div>
</section>
