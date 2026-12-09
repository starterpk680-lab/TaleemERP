<section class="py-16 lg:py-20">
    <div class="mx-auto max-w-7xl px-5 sm:px-8">
        @if ($s['title'])<x-public.section-heading :eyebrow="$s['eyebrow']" :title="$s['title']">{{ $s['text'] }}</x-public.section-heading>@endif
        <dl class="reveal mt-10 grid grid-cols-2 gap-px overflow-hidden rounded-3xl border bg-border {{ [2 => 'lg:grid-cols-2', 3 => 'lg:grid-cols-3', 4 => 'lg:grid-cols-4'][max(2, min(4, count($s['items'])))] }}">
            @foreach ($s['items'] as $item)
                <div class="flex flex-col-reverse bg-card p-6 text-center sm:p-8">
                    <dt class="mt-1 text-sm text-muted-foreground">{{ $item['label'] }}</dt>
                    <dd class="font-heading text-3xl font-bold tracking-tight text-primary sm:text-4xl">{{ $item['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    </div>
</section>
