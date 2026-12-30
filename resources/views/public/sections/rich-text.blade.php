<section class="pb-20 {{ $first ? 'pt-32' : 'pt-4' }} lg:pb-28">
    <div class="mx-auto px-5 sm:px-8 {{ $s['width'] === 'wide' ? 'max-w-5xl' : 'max-w-3xl' }}">
        @if ($s['eyebrow'])<p class="mk-eyebrow">{{ $s['eyebrow'] }}</p>@endif
        @if ($s['title'])<h2 class="mt-3 font-heading text-3xl leading-[1.15] font-bold tracking-tight text-balance sm:text-4xl">{{ $s['title'] }}</h2>@endif
        <div class="mk-prose {{ $s['title'] ? 'mt-6' : '' }}">{!! $s['html'] !!}</div>
    </div>
</section>
