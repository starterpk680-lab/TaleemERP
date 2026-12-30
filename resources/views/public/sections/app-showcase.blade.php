{{-- Sliding phones with real app screens. This list is what search engines and people without JavaScript get;
     the React slider (resources/js/public/app-showcase.tsx) takes its place just before it comes into view. --}}
@php
    $slides = collect($s['items'])->map(fn ($i) => [...collect($i)->only(['label', 'title', 'text', 'urdu', 'color'])->all(), 'picture' => \App\Modules\Cms\AppScreens::picture($i['screen'])])->values();
@endphp
@if ($slides->isNotEmpty())
<section class="relative py-16 lg:py-24" @if ($s['title']) aria-labelledby="app-{{ $sid }}" @else aria-label="The TaleemERP app" @endif>
    <div class="mx-auto max-w-7xl px-3 sm:px-8">
        @if ($s['title'])<x-public.section-heading class="px-2" :eyebrow="$s['eyebrow']" :title="$s['title']" :id="'app-'.$sid">{{ $s['text'] }}</x-public.section-heading>@endif

        <div class="mk-app-show {{ $slides->count() < 4 ? 'is-plain' : '' }} mt-10 lg:mt-14" data-app-showcase='@json($slides, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)'>
            <ul class="mk-app-list">
                @foreach ($slides as $slide)
                    <li class="mk-app-slide mk-app-{{ $slide['color'] }}">
                        <p class="text-sm font-semibold opacity-90">{{ $slide['label'] }}</p>
                        <h3 class="mt-2 font-heading text-2xl font-bold tracking-tight">{{ $slide['title'] }}</h3>
                        @if ($slide['urdu'])<p lang="ur" dir="rtl" class="mk-urdu mt-2 text-xl">{{ $slide['urdu'] }}</p>@endif
                        <p class="mt-3 text-[0.95rem] opacity-90">{{ $slide['text'] }}</p>
                        <img src="{{ $slide['picture']['small'] }}" alt="{{ $slide['picture']['alt'] }}" width="360" height="780" loading="lazy" decoding="async" class="mx-auto mt-6 w-56 rounded-[1.75rem] border-[6px] border-slate-950">
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="reveal mt-8 flex flex-col items-center gap-4">
            <div class="flex w-full flex-col justify-center gap-3 px-2 sm:w-auto sm:flex-row">
                @if ($s['primary']['label'] && $s['primary']['url'])<x-public.button :href="$s['primary']['url']" size="lg">{{ $s['primary']['label'] }}</x-public.button>@endif
                @if ($s['secondary']['label'] && $s['secondary']['url'])<x-public.button :href="$s['secondary']['url']" variant="secondary" size="lg">{{ $s['secondary']['label'] }}</x-public.button>@endif
            </div>
            @if ($s['note'])<p class="text-center text-xs text-muted-foreground">{{ $s['note'] }}</p>@endif
        </div>
    </div>
</section>
@endif
