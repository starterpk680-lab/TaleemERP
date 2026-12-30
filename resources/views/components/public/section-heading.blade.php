@props(['eyebrow' => null, 'title', 'center' => true, 'id' => null])
<div {{ $attributes->class(['reveal max-w-3xl', 'mx-auto text-center' => $center]) }}>
    @if ($eyebrow)
        <p class="mk-eyebrow {{ $center ? 'justify-center' : '' }}">{{ $eyebrow }}</p>
    @endif
    <h2 @if ($id) id="{{ $id }}" @endif class="mt-3 font-heading text-3xl leading-[1.15] font-bold tracking-tight text-balance sm:text-4xl lg:text-[2.75rem]">{{ $title }}</h2>
    @if (trim($slot))
        <p class="mt-4 text-base leading-relaxed text-muted-foreground text-pretty sm:text-lg">{{ $slot }}</p>
    @endif
</div>
