@props(['label' => 'taleemerp.store', 'sample' => true])
<div {{ $attributes->class(['mk-frame relative overflow-hidden rounded-2xl border bg-card shadow-2xl shadow-slate-900/10 dark:shadow-black/40']) }}>
    <div class="flex items-center gap-2 border-b bg-muted/40 px-4 py-2.5">
        <span class="flex gap-1.5" aria-hidden="true">
            <span class="size-2.5 rounded-full bg-[#ff5f57]"></span><span class="size-2.5 rounded-full bg-[#febc2e]"></span><span class="size-2.5 rounded-full bg-[#28c840]"></span>
        </span>
        <span class="mx-auto flex max-w-[60%] items-center gap-1.5 truncate rounded-md bg-card px-3 py-0.5 text-[11px] text-muted-foreground ring-1 ring-border">
            <x-icon name="lock" class="size-3" /> {{ $label }}
        </span>
        @if ($sample)
            <span class="shrink-0 rounded-full bg-accent/15 px-2 py-0.5 text-[10px] font-semibold tracking-wide whitespace-nowrap text-amber-700 uppercase dark:text-accent">Sample<span class="hidden sm:inline"> data</span></span>
        @endif
    </div>
    {{ $slot }}
</div>
