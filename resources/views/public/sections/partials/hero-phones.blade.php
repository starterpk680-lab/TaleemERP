{{-- The first slide as it looks when the slider (resources/js/public/app-showcase.tsx) takes over, so nothing jumps.
     The other slides are there as text, for people and search engines without JavaScript. --}}
@php($one = $slides[0])
<div class="mk-app-show mk-app-hero" data-app-showcase="hero" data-slides='@json($slides, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)'>
    <div class="mk-app-panel mk-app-{{ $one['color'] }}">
        <div class="mk-app-text">
            {{-- All titles share one cell, as in the slider: the highest one decides where the phones begin. --}}
            <div class="grid">
                @foreach ($slides as $slide)
                    <div class="col-start-1 row-start-1 flex items-end self-start justify-between gap-3 max-sm:block {{ $loop->first ? '' : 'invisible' }}" @unless ($loop->first) aria-hidden="true" @endunless>
                        <div>
                            <p class="mk-app-label">{{ $slide['label'] }}</p>
                            <p class="mk-app-title">{{ $slide['title'] }}</p>
                        </div>
                        @if ($slide['urdu'])<p lang="ur" dir="rtl" class="mk-urdu shrink-0 max-sm:w-fit">{{ $slide['urdu'] }}</p>@endif
                    </div>
                @endforeach
            </div>
        </div>
        <div class="mk-app-stage">
            <div class="mk-app-phone">
                <div class="mk-app-frame"><div class="mk-app-screen" style="background: {{ $one['picture']['bar'] }}">
                    <div class="mk-app-clock {{ $one['picture']['light'] ? 'text-white' : 'text-slate-900' }}" aria-hidden="true"><span>9:30</span><i></i><b></b></div>
                    <img src="{{ $one['picture']['src'] }}" srcset="{{ $one['picture']['small'] }} 360w, {{ $one['picture']['src'] }} 640w" sizes="(min-width: 1024px) 256px, 60vw" alt="{{ $one['picture']['alt'] }}" width="640" height="1387" decoding="sync">
                </div></div>
            </div>
        </div>
    </div>
    <ul class="sr-only">
        @foreach (array_slice($slides, 1) as $slide)
            <li>{{ $slide['label'] }}: {{ $slide['title'] }}. {{ $slide['text'] }} @if ($slide['urdu'])<span lang="ur" dir="rtl">{{ $slide['urdu'] }}</span>@endif</li>
        @endforeach
    </ul>
</div>
@if ($note)<p class="mt-3 text-center text-xs text-muted-foreground">{{ $note }}</p>@endif
