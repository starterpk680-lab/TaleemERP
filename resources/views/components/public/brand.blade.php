@props(['brand' => [], 'dark' => false])
@php $logo = $dark ? ($brand['on_dark'] ?? null) : ($brand['on_light'] ?? null); @endphp
<a href="{{ url('/') }}" {{ $attributes->class('flex shrink-0 items-center gap-2.5') }} aria-label="TaleemERP home">
    @if ($logo)
        <img src="{{ $logo }}" alt="TaleemERP" class="h-9 w-auto max-w-[11rem] object-contain">
    @else
        <img src="/favicon.svg" alt="" class="size-9" width="36" height="36">
        <span class="font-heading text-[1.15rem] font-bold tracking-tight">Taleem<span class="text-primary">ERP</span></span>
    @endif
</a>
