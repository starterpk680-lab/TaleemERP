@php $contact = $site['contact']; @endphp
<section id="get-started" class="scroll-mt-20 px-5 py-20 sm:px-8 lg:py-28">
    <div class="relative mx-auto max-w-7xl overflow-hidden rounded-[2rem] bg-sidebar px-6 py-14 text-center text-sidebar-foreground sm:px-12 lg:py-20">
        <div class="bg-grid pointer-events-none absolute inset-0 opacity-[0.07]" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -top-32 left-1/2 size-[34rem] -translate-x-1/2 rounded-full bg-primary/35 blur-[120px]" aria-hidden="true"></div>
        <div class="relative">
            @if ($s['show_wordmark'])
                <div class="reveal mx-auto h-20 w-full max-w-2xl text-white sm:h-28" data-wordmark role="img" aria-label="TaleemERP"></div>
            @endif
            <h2 class="reveal mx-auto mt-4 max-w-3xl font-heading text-3xl leading-[1.15] font-bold tracking-tight text-white text-balance sm:text-4xl lg:text-5xl">{{ $s['title'] }}</h2>
            @if ($s['text'])<p class="reveal mx-auto mt-5 max-w-2xl text-base text-sidebar-foreground/80 sm:text-lg">{{ $s['text'] }}</p>@endif

            <div class="reveal mt-9 flex flex-col justify-center gap-3 sm:flex-row">
                @if ($s['show_register'])
                    <x-public.button :href="$site['registerUrl']" variant="light" size="lg" icon="arrow-right" class="group">Get Started</x-public.button>
                @endif
                @if ($s['show_contact'])
                    <x-public.button href="/contact" :variant="$s['show_register'] ? 'outline-light' : 'light'" size="lg" icon="mail" class="group">Contact Us</x-public.button>
                @endif
                @if ($s['show_whatsapp'] && $site['whatsappUrl'])
                    <x-public.button :href="$site['whatsappUrl']" variant="outline-light" size="lg" icon="message-circle" class="group" target="_blank" rel="noopener">WhatsApp</x-public.button>
                @endif
                @if ($s['show_login'])
                    <x-public.button :href="route('login')" variant="outline-light" size="lg" icon="log-in" class="group">Sign In</x-public.button>
                @endif
            </div>
        </div>
    </div>
</section>
