<section id="features" class="scroll-mt-20 py-20 lg:py-28">
    <div class="mx-auto max-w-7xl px-5 sm:px-8">
        <x-public.section-heading eyebrow="Features" title="Everything you need to manage your institution">
            Twelve connected modules cover the work of a school day — from the admission desk to the accounts office and the exam hall. Use the ones you need; they all share the same student and staff records.
        </x-public.section-heading>

        <div class="mt-14 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($content['features'] as $i => $f)
                <article class="reveal mk-card group relative overflow-hidden rounded-2xl border bg-card p-6" style="--rd: {{ ($i % 3) * 0.05 }}s">
                    <div class="mk-card-glow pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-300 group-hover:opacity-100" aria-hidden="true"></div>
                    <div class="relative">
                        <span class="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary ring-1 ring-primary/15 transition-all duration-300 group-hover:scale-105 group-hover:bg-primary group-hover:text-primary-foreground"><x-icon :name="$f['icon']" class="size-6" /></span>
                        <h3 class="mt-5 font-heading text-lg font-semibold">{{ $f['title'] }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ $f['text'] }}</p>
                        <ul class="mt-4 space-y-1.5 border-t pt-4 text-sm">
                            @foreach ($f['points'] as $pt)
                                <li class="flex items-center gap-2"><x-icon name="check" class="size-4 shrink-0 text-primary" stroke-width="2.25" /> {{ $pt }}</li>
                            @endforeach
                        </ul>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="reveal mt-10 text-center">
            <x-public.button href="#feature-students" variant="secondary" icon="arrow-right" class="group">Explore all features in detail</x-public.button>
        </div>
    </div>
</section>
