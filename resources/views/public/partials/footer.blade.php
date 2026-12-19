@php
    $menus = $site['menus'];
    $columns = array_filter(['Platform' => $menus['footer_platform'] ?? [], 'Solutions' => $menus['footer_solutions'] ?? [], 'Company' => $menus['footer_company'] ?? []]);
    $socialIcons = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube'];
    $contact = $site['contact'];
@endphp
<footer class="border-t bg-card/60">
    <div class="mx-auto max-w-7xl px-5 py-14 sm:px-8 lg:py-16">
        <div class="grid gap-10 sm:grid-cols-2 lg:grid-cols-[1.4fr_repeat(4,1fr)]">
            <div class="max-w-sm sm:col-span-2 lg:col-span-1">
                <x-public.brand :brand="$site['brand']" />
                <p class="mt-4 text-sm leading-relaxed text-muted-foreground">School and academy management software for institutions in Pakistan. Students, attendance, fees, examinations, staff and payroll — organised in one place.</p>

                @if ($contact)
                    <ul class="mt-5 space-y-2 text-sm">
                        @isset($contact['email'])<li><a href="mailto:{{ $contact['email'] }}" class="flex items-center gap-2 text-muted-foreground hover:text-primary"><x-icon name="mail" class="size-4" /> {{ $contact['email'] }}</a></li>@endisset
                        @isset($contact['phone'])<li><a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact['phone']) }}" class="flex items-center gap-2 text-muted-foreground hover:text-primary"><x-icon name="phone" class="size-4" /> {{ $contact['phone'] }}</a></li>@endisset
                        @if ($site['whatsappUrl'])<li><a href="{{ $site['whatsappUrl'] }}" rel="noopener" target="_blank" class="flex items-center gap-2 text-muted-foreground hover:text-primary"><x-icon name="message-circle" class="size-4" /> WhatsApp</a></li>@endif
                        @isset($contact['address'])<li class="flex items-start gap-2 text-muted-foreground"><x-icon name="map-pin" class="mt-0.5 size-4 shrink-0" /> {{ $contact['address'] }}</li>@endisset
                    </ul>
                @endif

                @if ($site['social'])
                    <div class="mt-5 flex flex-wrap gap-2">
                        @foreach ($site['social'] as $network => $url)
                            <a href="{{ $url }}" rel="noopener" target="_blank" class="rounded-lg border px-3 py-1.5 text-xs font-medium text-muted-foreground hover:border-primary/40 hover:text-primary">{{ $socialIcons[$network] ?? ucfirst($network) }}</a>
                        @endforeach
                    </div>
                @endif
            </div>

            @foreach ($columns as $heading => $links)
                <div>
                    <h3 class="text-sm font-semibold">{{ $heading }}</h3>
                    <ul class="mt-4 space-y-2.5 text-sm">
                        @foreach ($links as $link)
                            <li><a href="{{ $link['url'] }}" @if ($link['new_tab']) target="_blank" rel="noopener" @endif class="text-muted-foreground transition-colors hover:text-primary">{{ $link['label'] }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endforeach

            <div>
                <h3 class="text-sm font-semibold">Account</h3>
                <ul class="mt-4 space-y-2.5 text-sm">
                    <li><a href="{{ route('login') }}" class="text-muted-foreground transition-colors hover:text-primary">Sign In</a></li>
                    <li><a href="{{ $site['registerUrl'] }}" class="text-muted-foreground transition-colors hover:text-primary">Register your institution</a></li>
                    <li><a href="{{ route('password.request') }}" class="text-muted-foreground transition-colors hover:text-primary">Forgot password</a></li>
                </ul>
            </div>
        </div>

        <div class="mt-12 flex flex-col gap-3 border-t pt-6 text-sm text-muted-foreground sm:flex-row sm:items-center sm:justify-between">
            <p>© {{ date('Y') }} TaleemERP. All rights reserved.</p>
            <ul class="flex flex-wrap gap-x-5 gap-y-2">
                @foreach ($menus['footer_legal'] ?? [] as $link)
                    <li><a href="{{ $link['url'] }}" class="hover:text-primary">{{ $link['label'] }}</a></li>
                @endforeach
            </ul>
        </div>
    </div>
</footer>
