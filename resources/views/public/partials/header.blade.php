@php
    $menu = $site['menus']['header'] ?? [];
    $path = '/'.ltrim(request()->path(), '/');
    $isActive = fn (array $item) => rtrim(strtok($item['url'], '#'), '/') === rtrim($path, '/') && ! str_starts_with($item['url'], '#')
        || collect($item['children'] ?? [])->contains(fn ($c) => rtrim(strtok($c['url'], '#'), '/') === rtrim($path, '/'));
    $target = fn (array $i) => $i['new_tab'] ? 'target=_blank rel=noopener' : '';
@endphp
<header id="site-header" class="mk-header fixed inset-x-0 top-0 z-50 transition-[background-color,box-shadow,border-color] duration-300">
    <div class="mx-auto flex h-16 max-w-7xl items-center gap-6 px-5 sm:px-8 lg:h-[4.5rem]">
        <x-public.brand :brand="$site['brand']" />

        {{-- Desktop navigation --}}
        <nav class="hidden flex-1 items-center justify-center lg:flex" aria-label="Main">
            <ul class="flex items-center gap-0.5 text-[0.92rem] font-medium">
                @foreach ($menu as $i => $item)
                    @if ($item['children'])
                        <li class="relative" data-dropdown>
                            <button type="button" @class(['mk-navlink flex items-center gap-1', 'is-active' => $isActive($item)]) aria-expanded="false" aria-controls="dd-{{ $i }}">
                                {{ $item['label'] }} <x-icon name="chevron-down" class="mk-chevron size-4 transition-transform duration-200" />
                            </button>
                            <div id="dd-{{ $i }}" class="mk-dropdown absolute left-1/2 top-full pt-3" role="menu">
                                <div class="{{ count($item['children']) > 4 ? 'w-[34rem] grid-cols-2' : 'w-[22rem] grid-cols-1' }} grid gap-1 rounded-2xl border bg-popover p-2 shadow-2xl shadow-slate-900/10">
                                    @foreach ($item['children'] as $child)
                                        <a href="{{ $child['url'] }}" role="menuitem" {!! $target($child) !!} class="group flex items-start gap-3 rounded-xl p-3 transition-colors hover:bg-muted">
                                            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground">
                                                <x-icon :name="$child['icon']" class="size-[18px]" />
                                            </span>
                                            <span>
                                                <span class="block text-sm font-semibold text-foreground">{{ $child['label'] }}</span>
                                                @if ($child['description'])<span class="block text-xs text-muted-foreground">{{ $child['description'] }}</span>@endif
                                            </span>
                                        </a>
                                    @endforeach
                                    <a href="{{ $item['url'] }}" role="menuitem" class="col-span-full mt-1 flex items-center justify-between rounded-xl bg-muted/60 px-3 py-2.5 text-sm font-medium text-primary hover:bg-muted">
                                        View {{ strtolower($item['label']) }} <x-icon name="arrow-right" class="size-4" />
                                    </a>
                                </div>
                            </div>
                        </li>
                    @else
                        <li><a href="{{ $item['url'] }}" {!! $target($item) !!} @class(['mk-navlink', 'is-active' => $isActive($item)]) @if ($isActive($item)) aria-current="page" @endif>{{ $item['label'] }}</a></li>
                    @endif
                @endforeach
            </ul>
        </nav>

        <div class="ml-auto hidden items-center gap-2 lg:flex">
            <a href="{{ route('login') }}" class="rounded-xl px-4 py-2 text-[0.92rem] font-medium text-muted-foreground transition-colors hover:text-foreground">Sign In</a>
            <x-public.button :href="$site['registerUrl']" size="sm" icon="arrow-right" class="group h-10 px-4">Get Started</x-public.button>
        </div>

        {{-- Mobile toggle --}}
        <button type="button" id="mobile-toggle" class="ml-auto flex size-10 items-center justify-center rounded-xl border bg-card lg:hidden" aria-expanded="false" aria-controls="mobile-menu" aria-label="Open menu">
            <span class="mk-burger" aria-hidden="true"><span></span><span></span><span></span></span>
        </button>
    </div>

    {{-- Mobile menu --}}
    <div id="mobile-menu" class="mk-mobile lg:hidden" aria-hidden="true" inert>
        <nav class="mx-auto max-h-[calc(100dvh-5rem)] max-w-7xl overflow-y-auto px-5 pb-6 sm:px-8" aria-label="Mobile">
            <ul class="divide-y rounded-2xl border bg-card shadow-xl">
                <li><a href="{{ url('/') }}" class="mk-mobilelink">Home</a></li>
                @foreach ($menu as $item)
                    @if ($item['children'])
                        <li data-mobile-group>
                            <button type="button" class="mk-mobilelink flex w-full items-center justify-between" aria-expanded="false">
                                {{ $item['label'] }} <x-icon name="chevron-down" class="mk-chevron size-4 transition-transform duration-200" />
                            </button>
                            <div class="mk-collapse">
                                <div class="overflow-hidden">
                                    <div class="grid gap-1 px-3 pb-3 sm:grid-cols-2">
                                        @foreach ($item['children'] as $child)
                                            <a href="{{ $child['url'] }}" {!! $target($child) !!} class="flex items-center gap-3 rounded-xl p-2.5 text-sm hover:bg-muted">
                                                <span class="flex size-8 items-center justify-center rounded-lg bg-primary/10 text-primary"><x-icon :name="$child['icon']" class="size-4" /></span>
                                                <span class="font-medium">{{ $child['label'] }}</span>
                                            </a>
                                        @endforeach
                                        <a href="{{ $item['url'] }}" class="flex items-center gap-3 rounded-xl p-2.5 text-sm font-medium text-primary hover:bg-muted">View {{ strtolower($item['label']) }} <x-icon name="arrow-right" class="size-4" /></a>
                                    </div>
                                </div>
                            </div>
                        </li>
                    @else
                        <li><a href="{{ $item['url'] }}" {!! $target($item) !!} class="mk-mobilelink">{{ $item['label'] }}</a></li>
                    @endif
                @endforeach
            </ul>
            <div class="mt-4 grid grid-cols-2 gap-3">
                <x-public.button :href="route('login')" variant="secondary">Sign In</x-public.button>
                <x-public.button :href="$site['registerUrl']" icon="arrow-right" class="group">Get Started</x-public.button>
            </div>
        </nav>
    </div>
</header>
