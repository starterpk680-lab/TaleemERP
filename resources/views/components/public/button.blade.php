@props(['href', 'variant' => 'primary', 'size' => 'md', 'icon' => null])
@php
    $base = 'mk-btn inline-flex items-center justify-center gap-2 rounded-xl font-medium whitespace-nowrap transition-all duration-200 active:scale-[.98] focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/40';
    $sizes = ['sm' => 'h-9 px-3.5 text-sm', 'md' => 'h-11 px-5 text-[0.95rem]', 'lg' => 'h-12 px-6 text-base'];
    $variants = [
        'primary' => 'bg-primary text-primary-foreground shadow-lg shadow-primary/25 hover:bg-primary/90 hover:shadow-xl hover:shadow-primary/30 hover:-translate-y-px',
        'secondary' => 'border bg-card text-foreground shadow-sm hover:border-primary/40 hover:text-primary hover:-translate-y-px',
        'ghost' => 'text-muted-foreground hover:bg-muted hover:text-foreground',
        'light' => 'bg-white text-slate-900 shadow-lg shadow-black/20 hover:bg-white/90 hover:-translate-y-px',
        'outline-light' => 'border border-white/25 text-white hover:bg-white/10 hover:-translate-y-px',
    ];
@endphp
<a href="{{ $href }}" data-variant="{{ $variant }}" {{ $attributes->class([$base, $sizes[$size], $variants[$variant]]) }}>
    {{ $slot }}
    @if ($icon)
        <x-icon :name="$icon" class="size-4 transition-transform duration-200 group-hover:translate-x-0.5" />
    @endif
</a>
