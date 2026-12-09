@php $contact = $site['contact']; $contactErrors = $errors->any() && old('_form') === 'contact'; @endphp
<section id="contact" class="scroll-mt-20 py-20 lg:py-28">
    <div class="mx-auto grid max-w-7xl gap-12 px-5 sm:px-8 lg:grid-cols-[0.9fr_1.1fr] lg:gap-16">
        <div class="reveal">
            @if ($s['eyebrow'])<p class="mk-eyebrow">{{ $s['eyebrow'] }}</p>@endif
            @if ($s['title'])<h2 class="mt-3 font-heading text-3xl leading-[1.15] font-bold tracking-tight text-balance sm:text-4xl">{{ $s['title'] }}</h2>@endif
            @if ($s['text'])<p class="mt-4 leading-relaxed text-muted-foreground sm:text-lg">{{ $s['text'] }}</p>@endif

            <ul class="mt-8 grid gap-3">
                @isset($contact['phone'])
                    <li><a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact['phone']) }}" class="mk-card flex items-center gap-4 rounded-2xl border bg-card p-4 hover:border-primary/40"><span class="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary"><x-icon name="phone" class="size-5" /></span><span><span class="block text-xs text-muted-foreground">Call us</span><span class="font-semibold">{{ $contact['phone'] }}</span></span></a></li>
                @endisset
                @if ($site['whatsappUrl'])
                    <li><a href="{{ $site['whatsappUrl'] }}" target="_blank" rel="noopener" class="mk-card flex items-center gap-4 rounded-2xl border bg-card p-4 hover:border-primary/40"><span class="flex size-11 items-center justify-center rounded-xl bg-success/10 text-success"><x-icon name="message-circle" class="size-5" /></span><span><span class="block text-xs text-muted-foreground">WhatsApp</span><span class="font-semibold">Chat with us</span></span></a></li>
                @endif
                @isset($contact['email'])
                    <li><a href="mailto:{{ $contact['email'] }}" class="mk-card flex items-center gap-4 rounded-2xl border bg-card p-4 hover:border-primary/40"><span class="flex size-11 items-center justify-center rounded-xl bg-secondary/10 text-secondary"><x-icon name="mail" class="size-5" /></span><span><span class="block text-xs text-muted-foreground">Email</span><span class="font-semibold break-all">{{ $contact['email'] }}</span></span></a></li>
                @endisset
                @isset($contact['address'])
                    <li class="flex items-center gap-4 rounded-2xl border bg-card p-4"><span class="flex size-11 items-center justify-center rounded-xl bg-accent/15 text-amber-700 dark:text-accent"><x-icon name="map-pin" class="size-5" /></span><span><span class="block text-xs text-muted-foreground">Address</span><span class="font-semibold">{{ $contact['address'] }}</span></span></li>
                @endisset
            </ul>
        </div>

        <div class="reveal" style="--rd: .1s">
            @if (session('contact_sent'))
                <div class="flex h-full flex-col items-center justify-center rounded-3xl border bg-card p-10 text-center" role="status">
                    <span class="flex size-14 items-center justify-center rounded-full bg-success/10 text-success"><x-icon name="circle-check" class="size-7" /></span>
                    <p class="mt-4 font-heading text-xl font-semibold">Message sent</p>
                    <p class="mt-2 max-w-sm text-muted-foreground">{{ $s['success'] ?: 'Thank you — we will contact you soon.' }}</p>
                </div>
            @else
                <form method="post" action="{{ route('contact.store') }}" class="grid gap-4 rounded-3xl border bg-card p-6 shadow-sm sm:p-8" novalidate>
                    @csrf
                    <input type="hidden" name="_form" value="contact">
                    <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                    @if ($s['form_title'])<h3 class="font-heading text-xl font-semibold">{{ $s['form_title'] }}</h3>@endif
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ([['name', 'Your name', 'text', true, 'name'], ['institution', 'Institution (optional)', 'text', false, 'organization'], ['phone', 'Mobile number', 'tel', false, 'tel'], ['email', 'Email', 'email', false, 'email']] as [$name, $label, $type, $required, $auto])
                            <label class="grid gap-1.5 text-sm font-medium">
                                <span>{{ $label }} @if ($required)<span class="text-destructive">*</span>@endif</span>
                                <input type="{{ $type }}" name="{{ $name }}" value="{{ old($name) }}" autocomplete="{{ $auto }}" @if ($required) required @endif @if ($name === 'phone') placeholder="03XX XXXXXXX" inputmode="tel" @endif @class(['mk-input', 'border-destructive' => $contactErrors && $errors->has($name)])>
                                @if ($contactErrors && $errors->has($name))<span class="text-xs font-normal text-destructive">{{ $errors->first($name) }}</span>@endif
                            </label>
                        @endforeach
                    </div>
                    <p class="-mt-2 text-xs text-muted-foreground">Give a mobile number or an email address so we can reply.</p>
                    <label class="grid gap-1.5 text-sm font-medium">
                        <span>Message <span class="text-destructive">*</span></span>
                        <textarea name="message" rows="5" required @class(['mk-input min-h-32 py-2.5', 'border-destructive' => $contactErrors && $errors->has('message')])>{{ old('message') }}</textarea>
                        @if ($contactErrors && $errors->has('message'))<span class="text-xs font-normal text-destructive">{{ $errors->first('message') }}</span>@endif
                    </label>
                    <div class="flex justify-end">
                        <button type="submit" class="mk-btn inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-primary px-6 font-medium text-primary-foreground shadow-lg shadow-primary/25 hover:bg-primary/90">Send message <x-icon name="send" class="size-4" /></button>
                    </div>
                </form>
            @endif
        </div>
    </div>
</section>
