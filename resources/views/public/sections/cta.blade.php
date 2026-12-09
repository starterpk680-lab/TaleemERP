<section id="get-started" class="scroll-mt-20 px-5 py-20 sm:px-8 lg:py-28">
    <div class="relative mx-auto max-w-7xl overflow-hidden rounded-[2rem] bg-sidebar px-6 py-14 text-center text-sidebar-foreground sm:px-12 lg:py-20">
        <div class="bg-grid pointer-events-none absolute inset-0 opacity-[0.07]" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -top-32 left-1/2 size-[34rem] -translate-x-1/2 rounded-full bg-primary/35 blur-[120px]" aria-hidden="true"></div>
        <div class="relative">
            <div id="brand-wordmark" class="reveal mx-auto h-20 w-full max-w-2xl text-white sm:h-28" role="img" aria-label="TaleemERP"></div>
            <h2 class="reveal mx-auto mt-4 max-w-3xl font-heading text-3xl leading-[1.15] font-bold tracking-tight text-white text-balance sm:text-4xl lg:text-5xl">Bring your school management into one organised system.</h2>
            <p class="reveal mx-auto mt-5 max-w-2xl text-base text-sidebar-foreground/80 sm:text-lg">Spend less time managing paperwork and more time focusing on education. Discover a simpler way to manage your institution with TaleemERP.</p>

            <div class="reveal mt-9 flex flex-col justify-center gap-3 sm:flex-row">
                @if ($registerUrl)
                    <x-public.button :href="$registerUrl" variant="light" size="lg" icon="arrow-right" class="group">Get Started</x-public.button>
                @endif
                @if (isset($contact['email']))
                    <x-public.button :href="'mailto:'.$contact['email'].'?subject='.rawurlencode('TaleemERP for our institution')" :variant="$registerUrl ? 'outline-light' : 'light'" size="lg" icon="mail" class="group">Contact Us</x-public.button>
                @endif
                @if ($whatsappUrl)
                    <x-public.button :href="$whatsappUrl" variant="outline-light" size="lg" icon="message-circle" class="group" target="_blank" rel="noopener">WhatsApp</x-public.button>
                @endif
                <x-public.button :href="route('login')" variant="outline-light" size="lg" icon="log-in" class="group">Sign In</x-public.button>
            </div>

            @unless ($registerUrl)
                <p class="reveal mx-auto mt-6 max-w-xl text-sm text-sidebar-foreground/70">
                    Online registration for new institutions is opening soon.
                    @if ($contact)
                        Until then, contact us{{ isset($contact['phone']) ? ' on '.$contact['phone'] : '' }} and we'll set up your institution for you.
                    @endif
                </p>
            @endunless
        </div>
    </div>
</section>
