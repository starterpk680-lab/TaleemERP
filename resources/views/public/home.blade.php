@php
    $features = [
        ['M12 6.25c-2.1-1.45-4.75-1.8-7.25-1.55v11.9c2.5-.25 5.15.1 7.25 1.55 2.1-1.45 4.75-1.8 7.25-1.55V4.7c-2.5-.25-5.15.1-7.25 1.55Zm0 0v11.9', 'Students & admissions', 'Complete admission records, guardians, documents, ID cards, promotions and withdrawals.'],
        ['M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25H12', 'Individual fee plans', 'Every student has their own fee. Generate monthly invoices, collect partial payments, print receipts.'],
        ['M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z', 'Mobile attendance', 'Mark a whole class in seconds from a phone, with absence streaks shown for every student.'],
        ['M4.26 10.15A50.6 50.6 0 0 0 2.66 15.7a60.4 60.4 0 0 1 9.34 4.8 60.4 60.4 0 0 1 9.34-4.8 50.6 50.6 0 0 0-1.6-5.55M12 3.5 2.25 8.25 12 13l9.75-4.75L12 3.5Z', 'Exams & question papers', 'Marks entry, positions, report cards and a paper builder with optional Urdu questions.'],
        ['M15 19.13a9.38 9.38 0 0 0 2.63.37 9.34 9.34 0 0 0 4.12-.95 4.13 4.13 0 0 0-7.53-2.5M15 19.13v-.01c0-1.12-.29-2.17-.79-3.08M15 19.13v.1A12.32 12.32 0 0 1 8.62 21a12.32 12.32 0 0 1-6.37-1.77v-.11a6.38 6.38 0 0 1 11.96-3.08M12 6.38a3.38 3.38 0 1 1-6.75 0 3.38 3.38 0 0 1 6.75 0Zm8.25 2.25a2.63 2.63 0 1 1-5.25 0 2.63 2.63 0 0 1 5.25 0Z', 'Staff & payroll', 'Employee records, individual salaries with history, monthly payroll and payslips.'],
        ['M9 12.75 11.25 15 15 9.75m-3-7.04A11.96 11.96 0 0 1 3.6 6 12 12 0 0 0 3 9.75c0 5.6 3.82 10.3 9 11.62 5.18-1.33 9-6.03 9-11.62 0-1.31-.21-2.57-.6-3.75h-.15c-3.2 0-6.1-1.25-8.25-3.29Z', 'Private & secure', 'Every institution is fully isolated. Roles, permissions and an audit trail for every action.'],
    ];
@endphp
<!DOCTYPE html>
<html lang="en" data-appearance="{{ $appearance ?? 'system' }}" @class(['dark' => ($appearance ?? 'system') === 'dark'])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>TaleemERP · School & Academy Management for Pakistan</title>
    <meta name="description" content="TaleemERP is a complete school, academy and coaching centre management system: admissions, fees, attendance, exams, payroll and parent portals, built for institutions in Pakistan.">
    <meta property="og:title" content="TaleemERP · School & Academy Management">
    <meta property="og:description" content="Admissions, fees, attendance, exams and payroll in one simple system for schools and academies in Pakistan.">
    <script>(function(){var m=@json($appearance ?? 'system');if(m==='system'&&window.matchMedia('(prefers-color-scheme: dark)').matches){document.documentElement.classList.add('dark')}})();</script>
    <style id="taleem-tokens">{!! $tokenCss ?? '' !!}</style>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/favicon.ico" sizes="any">
    @vite(['resources/css/app.css', 'resources/js/islands/home.tsx'])
    <style>
        .reveal{opacity:0;transform:translateY(14px);transition:opacity .6s cubic-bezier(.22,1,.36,1),transform .6s cubic-bezier(.22,1,.36,1)}
        .reveal.in{opacity:1;transform:none}
        @media (prefers-reduced-motion: reduce){.reveal{opacity:1;transform:none}}
    </style>
</head>
<body class="antialiased">
    <header id="top" class="sticky top-0 z-40 border-b border-transparent bg-background/70 backdrop-blur-md transition-colors">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-5">
            <a href="/" class="flex items-center gap-2.5">
                <img src="/favicon.svg" alt="" class="size-9">
                <span class="font-heading text-lg font-bold tracking-tight">Taleem<span class="text-primary">ERP</span></span>
            </a>
            <nav class="flex items-center gap-2">
                <a href="#features" class="hidden rounded-lg px-3 py-2 text-sm font-medium text-muted-foreground transition hover:text-foreground sm:inline-block">Features</a>
                <a href="{{ route('login') }}" class="inline-flex h-10 items-center rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground shadow-sm shadow-primary/20 transition hover:bg-primary/90 active:scale-[.98]">Sign in</a>
            </nav>
        </div>
    </header>

    <main>
        <section class="relative overflow-hidden">
            <div class="bg-grid pointer-events-none absolute inset-0 opacity-60 [mask-image:radial-gradient(ellipse_at_top,black,transparent_70%)]"></div>
            <div class="pointer-events-none absolute -top-40 left-1/2 size-[42rem] -translate-x-1/2 rounded-full bg-primary/20 blur-[120px]"></div>
            <div class="relative mx-auto grid max-w-6xl grid-cols-1 gap-12 px-5 pt-16 pb-20 sm:pt-24 lg:grid-cols-[1.1fr_1fr] lg:items-center">
                <div class="reveal min-w-0 space-y-7">
                    <span class="inline-flex items-center gap-2 rounded-full border bg-card px-3 py-1 text-xs font-medium text-muted-foreground shadow-sm">
                        <span class="size-1.5 rounded-full bg-primary"></span> Built for schools, academies & coaching centres in Pakistan
                    </span>
                    <h1 class="font-heading text-4xl leading-[1.08] font-bold tracking-tight sm:text-5xl lg:text-6xl">
                        Run your
                        <span id="hero-rotating" class="inline-flex rounded-xl bg-primary px-3 py-0.5 text-primary-foreground sm:px-4"
                              data-words='["school","academy","coaching centre","tuition centre"]'>school</span>
                        <br class="hidden sm:block"> from <span class="bg-gradient-to-r from-primary to-secondary bg-clip-text text-transparent">one simple system</span>.
                    </h1>
                    <p class="max-w-xl text-lg text-muted-foreground">Admissions, individual fee plans, attendance, exams, payroll and parent portals: fast on any phone and simple enough for every staff member.</p>

                    <form id="find-school" class="max-w-md rounded-2xl border bg-card p-2 shadow-lg shadow-black/5">
                        <label for="school-slug" class="sr-only">Your school address</label>
                        <div class="flex gap-2">
                            <div class="flex min-w-0 flex-1 items-center rounded-xl pl-3 text-sm text-muted-foreground">
                                <span class="shrink-0">/app/</span>
                                <input id="school-slug" placeholder="your-school" autocomplete="off" autocapitalize="none" class="h-11 min-w-0 flex-1 bg-transparent pr-2 text-foreground outline-none">
                            </div>
                            <button class="h-11 shrink-0 rounded-xl bg-primary px-5 text-sm font-medium text-primary-foreground transition hover:bg-primary/90 active:scale-[.98]">Go to school</button>
                        </div>
                    </form>
                    <p class="text-sm text-muted-foreground">Already on TaleemERP? Enter your school's address above, or <a href="{{ route('login') }}" class="font-medium text-primary hover:underline">sign in with email</a>.</p>
                </div>

                <div class="reveal relative min-w-0" style="transition-delay:.12s">
                    <div class="absolute -inset-4 rounded-[2rem] bg-gradient-to-br from-primary/25 via-transparent to-secondary/25 blur-2xl"></div>
                    <div class="surface-card relative overflow-hidden p-0">
                        <div class="flex items-center gap-1.5 border-b px-4 py-3">
                            <span class="size-2.5 rounded-full bg-destructive/70"></span><span class="size-2.5 rounded-full bg-warning/70"></span><span class="size-2.5 rounded-full bg-success/70"></span>
                            <span class="ml-3 text-xs text-muted-foreground">Dashboard preview</span>
                        </div>
                        <div class="grid grid-cols-[3.25rem_1fr]">
                            <div class="space-y-3 bg-sidebar p-3">
                                <img src="/favicon.svg" alt="" class="size-7">
                                @foreach (range(1, 5) as $i)
                                    <div class="h-7 rounded-md {{ $i === 1 ? 'bg-primary' : 'bg-white/10' }}"></div>
                                @endforeach
                            </div>
                            <div class="space-y-3 p-4">
                                <div class="grid grid-cols-3 gap-2.5">
                                    @foreach ([['Students', 'bg-primary/10 text-primary'], ['Present', 'bg-success/10 text-success'], ['Fees', 'bg-secondary/10 text-secondary']] as [$label, $tone])
                                        <div class="rounded-xl border p-3">
                                            <div class="mb-2 size-6 rounded-md {{ $tone }}"></div>
                                            <div class="text-[11px] text-muted-foreground">{{ $label }}</div>
                                            <div class="mt-1 h-3 w-12 rounded bg-muted"></div>
                                        </div>
                                    @endforeach
                                </div>
                                <div class="rounded-xl border p-3">
                                    <div class="mb-3 h-3 w-24 rounded bg-muted"></div>
                                    <div class="flex h-28 items-end gap-2">
                                        @foreach ([40, 62, 48, 75, 58, 88, 70] as $h)
                                            <div class="flex-1 rounded-t-md bg-gradient-to-t from-primary/60 to-primary" style="height: {{ $h }}%"></div>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="space-y-2 rounded-xl border p-3">
                                    @foreach (range(1, 3) as $i)
                                        <div class="flex items-center gap-2"><div class="size-6 rounded-full bg-muted"></div><div class="h-2.5 flex-1 rounded bg-muted"></div><div class="h-2.5 w-10 rounded bg-success/30"></div></div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section id="features" class="border-t bg-card/40 py-20">
            <div class="mx-auto max-w-6xl px-5">
                <div class="reveal mx-auto mb-12 max-w-2xl text-center">
                    <h2 class="font-heading text-3xl font-bold tracking-tight sm:text-4xl">Everything a small institution needs</h2>
                    <p class="mt-3 text-muted-foreground">Designed around how schools in Pakistan actually work, without expensive features you will never use.</p>
                </div>
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($features as $i => [$icon, $title, $text])
                        <article class="reveal surface-card p-6 transition-transform duration-200 hover:-translate-y-1" style="transition-delay: {{ $i * 0.05 }}s">
                            <div class="mb-4 flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" class="size-6"><path d="{{ $icon }}"/></svg>
                            </div>
                            <h3 class="font-heading text-lg font-semibold">{{ $title }}</h3>
                            <p class="mt-1.5 text-sm text-muted-foreground">{{ $text }}</p>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>
        <section class="relative overflow-hidden bg-sidebar py-16 text-white sm:py-20">
            <div class="bg-grid pointer-events-none absolute inset-0 opacity-[0.07]"></div>
            <div class="pointer-events-none absolute left-1/2 top-1/2 size-[36rem] -translate-x-1/2 -translate-y-1/2 rounded-full bg-primary/30 blur-[120px]"></div>
            <div class="relative mx-auto max-w-6xl px-5 text-center">
                <p class="reveal text-sm font-medium tracking-wide text-accent uppercase">One platform · every campus</p>
                <div id="brand-wordmark" class="reveal mx-auto mt-4 h-32 w-full max-w-4xl sm:h-48" role="img" aria-label="TaleemERP"></div>
                <p class="reveal mx-auto mt-4 max-w-xl text-sm text-white/70">Move your cursor over the letters, or drag them. From admissions to report cards, every part of your institution fits together.</p>
            </div>
        </section>
    </main>

    <footer class="border-t py-10">
        <div class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-4 px-5 text-sm text-muted-foreground sm:flex-row">
            <div class="flex items-center gap-2"><img src="/favicon.svg" alt="" class="size-6"> © {{ date('Y') }} TaleemERP</div>
            <div>School & academy management for Pakistan</div>
        </div>
    </footer>

    <script>
        (function () {
            var header = document.getElementById('top');
            var onScroll = function () { header.classList.toggle('border-border', window.scrollY > 8); };
            window.addEventListener('scroll', onScroll, { passive: true }); onScroll();

            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
            }, { threshold: 0.12 });
            document.querySelectorAll('.reveal').forEach(function (el) { io.observe(el); });
            // Never leave content hidden (print, screenshots, very old browsers).
            setTimeout(function () { document.querySelectorAll('.reveal').forEach(function (el) { el.classList.add('in'); }); }, 1800);

            document.getElementById('find-school').addEventListener('submit', function (e) {
                e.preventDefault();
                var slug = document.getElementById('school-slug').value.trim().toLowerCase().replace(/[^a-z0-9-]/g, '');
                if (slug.length >= 3) { window.location.href = '/app/' + slug + '/login'; }
            });
        })();
    </script>
</body>
</html>
