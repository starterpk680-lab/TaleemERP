@php $nav = $content['nav']; $getStarted = $registerUrl ?? '#get-started'; @endphp
<header id="site-header" class="mk-header fixed inset-x-0 top-0 z-50 transition-[background-color,box-shadow,border-color] duration-300">
    <div class="mx-auto flex h-16 max-w-7xl items-center gap-6 px-5 sm:px-8 lg:h-[4.5rem]">
        <a href="#top" class="flex shrink-0 items-center gap-2.5" aria-label="TaleemERP home">
            <img src="/favicon.svg" alt="" class="size-9" width="36" height="36">
            <span class="font-heading text-[1.15rem] font-bold tracking-tight">Taleem<span class="text-primary">ERP</span></span>
        </a>

        {{-- Desktop navigation --}}
        <nav class="hidden flex-1 items-center justify-center lg:flex" aria-label="Main">
            <ul class="flex items-center gap-1 text-[0.92rem] font-medium">
                <li><a href="#top" class="mk-navlink" data-nav="top">Home</a></li>
                @foreach (['features' => 'Features', 'solutions' => 'Solutions'] as $key => $label)
                    <li class="relative" data-dropdown>
                        <button type="button" class="mk-navlink flex items-center gap-1" aria-expanded="false" aria-controls="dd-{{ $key }}" data-nav="{{ $key }}">
                            {{ $label }} <x-icon name="chevron-down" class="mk-chevron size-4 transition-transform duration-200" />
                        </button>
                        <div id="dd-{{ $key }}" class="mk-dropdown absolute left-1/2 top-full pt-3" role="menu">
                            <div class="{{ $key === 'features' ? 'w-[34rem] grid-cols-2' : 'w-[22rem] grid-cols-1' }} grid gap-1 rounded-2xl border bg-popover p-2 shadow-2xl shadow-slate-900/10">
                                @foreach ($nav[$key] as $item)
                                    <a href="{{ $item['href'] }}" role="menuitem" class="group flex items-start gap-3 rounded-xl p-3 transition-colors hover:bg-muted">
                                        <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary transition-colors group-hover:bg-primary group-hover:text-primary-foreground">
                                            <x-icon :name="$item['icon']" class="size-[18px]" />
                                        </span>
                                        <span>
                                            <span class="block text-sm font-semibold text-foreground">{{ $item['title'] }}</span>
                                            <span class="block text-xs text-muted-foreground">{{ $item['text'] }}</span>
                                        </span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    </li>
                @endforeach
                <li><a href="#how-it-works" class="mk-navlink" data-nav="how-it-works">How It Works</a></li>
                <li><a href="#about" class="mk-navlink" data-nav="about">About Us</a></li>
                <li><a href="#get-started" class="mk-navlink" data-nav="get-started">Contact</a></li>
            </ul>
        </nav>

        <div class="ml-auto hidden items-center gap-2 lg:flex">
            <a href="{{ route('login') }}" class="rounded-xl px-4 py-2 text-[0.92rem] font-medium text-muted-foreground transition-colors hover:text-foreground">Sign In</a>
            <x-public.button :href="$getStarted" size="sm" icon="arrow-right" class="group h-10 px-4">Get Started</x-public.button>
        </div>

        {{-- Mobile toggle --}}
        <button type="button" id="mobile-toggle" class="ml-auto flex size-10 items-center justify-center rounded-xl border bg-card lg:hidden" aria-expanded="false" aria-controls="mobile-menu" aria-label="Open menu">
            <span class="mk-burger" aria-hidden="true"><span></span><span></span><span></span></span>
        </button>
    </div>

    {{-- Mobile menu --}}
    <div id="mobile-menu" class="mk-mobile lg:hidden" aria-hidden="true">
        <nav class="mx-auto max-w-7xl px-5 pb-6 sm:px-8" aria-label="Mobile">
            <ul class="divide-y rounded-2xl border bg-card shadow-xl">
                <li><a href="#top" class="mk-mobilelink">Home</a></li>
                @foreach (['features' => 'Features', 'solutions' => 'Solutions'] as $key => $label)
                    <li data-mobile-group>
                        <button type="button" class="mk-mobilelink flex w-full items-center justify-between" aria-expanded="false">
                            {{ $label }} <x-icon name="chevron-down" class="mk-chevron size-4 transition-transform duration-200" />
                        </button>
                        <div class="mk-collapse">
                            <div class="overflow-hidden">
                                <div class="grid gap-1 px-3 pb-3 sm:grid-cols-2">
                                    @foreach ($nav[$key] as $item)
                                        <a href="{{ $item['href'] }}" class="flex items-center gap-3 rounded-xl p-2.5 text-sm hover:bg-muted">
                                            <span class="flex size-8 items-center justify-center rounded-lg bg-primary/10 text-primary"><x-icon :name="$item['icon']" class="size-4" /></span>
                                            <span class="font-medium">{{ $item['title'] }}</span>
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </li>
                @endforeach
                <li><a href="#how-it-works" class="mk-mobilelink">How It Works</a></li>
                <li><a href="#about" class="mk-mobilelink">About Us</a></li>
                <li><a href="#get-started" class="mk-mobilelink">Contact</a></li>
            </ul>
            <div class="mt-4 grid grid-cols-2 gap-3">
                <x-public.button :href="route('login')" variant="secondary">Sign In</x-public.button>
                <x-public.button :href="$getStarted" icon="arrow-right" class="group">Get Started</x-public.button>
            </div>
        </nav>
    </div>
</header>
