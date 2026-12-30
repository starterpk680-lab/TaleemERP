@php $types = \App\Models\Institution::TYPE_LABELS; $quoteErrors = $errors->any() && old('_form') === 'quote'; @endphp
<section id="plans" class="scroll-mt-20 py-20 lg:py-28">
    <div class="mx-auto max-w-7xl px-5 sm:px-8">
        @if ($s['title'])<x-public.section-heading :eyebrow="$s['eyebrow']" :title="$s['title']">{{ $s['text'] }}</x-public.section-heading>@endif

        @if ($s['plans'])
            <div @class(['mt-14 grid gap-5', 'md:grid-cols-2' => count($s['plans']) === 2, 'md:grid-cols-2 lg:grid-cols-3' => count($s['plans']) >= 3, 'mx-auto max-w-lg' => count($s['plans']) === 1])>
                @foreach ($s['plans'] as $i => $plan)
                    <article @class(['reveal relative flex flex-col rounded-3xl border bg-card p-7 transition-shadow hover:shadow-xl', 'border-primary shadow-lg shadow-primary/10 ring-1 ring-primary' => $plan['featured']]) style="--rd: {{ $i * 0.06 }}s">
                        @if ($plan['featured'])
                            <span class="absolute -top-3 left-7 rounded-full bg-primary px-3 py-1 text-xs font-semibold text-primary-foreground shadow">Most popular</span>
                        @endif
                        <h3 class="font-heading text-2xl font-bold">{{ $plan['name'] }}</h3>
                        @if ($plan['description'])<p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ $plan['description'] }}</p>@endif
                        <p class="mt-5 font-heading text-xl font-semibold text-primary">Contact for quote</p>
                        <p class="text-xs text-muted-foreground">{{ $plan['trial_days'] }}-day free trial after approval</p>
                        <dl class="mt-5 grid grid-cols-3 gap-2 rounded-2xl bg-muted/60 p-3 text-center text-xs">
                            @foreach ($plan['limits'] as $label => $value)
                                <div><dt class="text-muted-foreground">{{ $label }}</dt><dd class="mt-0.5 text-sm font-semibold">{{ $value }}</dd></div>
                            @endforeach
                        </dl>
                        @if ($plan['features'])
                            <ul class="mt-5 space-y-2.5 text-sm">
                                @foreach ($plan['features'] as $feature)
                                    <li class="flex gap-2.5"><x-icon name="circle-check" class="mt-0.5 size-4 shrink-0 text-primary" /> {{ $feature }}</li>
                                @endforeach
                            </ul>
                        @endif
                        <div class="mt-auto pt-7">
                            <button type="button" data-quote-open data-plan="{{ $plan['id'] }}" data-plan-name="{{ $plan['name'] }}" @class(['mk-btn inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl px-5 font-medium transition-all active:scale-[.98]', 'bg-primary text-primary-foreground shadow-lg shadow-primary/25 hover:bg-primary/90' => $plan['featured'], 'border bg-card hover:border-primary/40 hover:text-primary' => ! $plan['featured']])>
                                {{ $s['button_label'] ?: 'Request a Quote' }} <x-icon name="arrow-right" class="size-4" />
                            </button>
                        </div>
                    </article>
                @endforeach
            </div>
        @else
            <div class="reveal mx-auto mt-12 max-w-xl rounded-2xl border bg-card p-8 text-center">
                <p class="font-semibold">Plans are being prepared.</p>
                <button type="button" data-quote-open class="mt-4 inline-flex items-center gap-2 font-medium text-primary hover:underline">Request a quote <x-icon name="arrow-right" class="size-4" /></button>
            </div>
        @endif

        @if ($s['note'])<p class="reveal mx-auto mt-8 max-w-2xl text-center text-sm text-muted-foreground">{{ $s['note'] }}</p>@endif
    </div>

    <dialog id="quote-dialog" class="mk-dialog m-auto w-[min(40rem,calc(100vw-1.5rem))] rounded-3xl border bg-card p-0 text-foreground shadow-2xl backdrop:bg-slate-950/60 backdrop:backdrop-blur-sm" aria-labelledby="quote-title" @if ($quoteErrors) data-open-on-load @endif>
        <form method="post" action="{{ route('quote.store') }}" class="grid max-h-[90dvh] gap-4 overflow-y-auto p-6 sm:p-8" novalidate>
            @csrf
            <input type="hidden" name="_form" value="quote">
            <input type="hidden" name="plan_id" value="{{ old('plan_id') }}" data-quote-plan>
            <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 id="quote-title" class="font-heading text-2xl font-bold">Request a quote</h2>
                    <p class="mt-1 text-sm text-muted-foreground"><span data-quote-plan-label>{{ old('plan_id') ? '' : 'Tell us about your institution.' }}</span> We'll contact you with a quote — no obligation.</p>
                </div>
                <button type="button" data-quote-close class="flex size-9 shrink-0 items-center justify-center rounded-full hover:bg-muted" aria-label="Close"><x-icon name="x" class="size-5" /></button>
            </div>
            @if ($quoteErrors)
                <p class="rounded-xl bg-destructive/10 p-3 text-sm text-destructive">Please check the highlighted fields.</p>
            @endif
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ([
                    ['institution_name', 'Institution name', 'text', true, 'organization'],
                    ['contact_person', 'Your name', 'text', true, 'name'],
                    ['phone', 'Mobile number', 'tel', true, 'tel'],
                    ['email', 'Email (optional)', 'email', false, 'email'],
                    ['city', 'City', 'text', false, 'address-level2'],
                ] as [$name, $label, $type, $required, $auto])
                    <label class="grid gap-1.5 text-sm font-medium">
                        <span>{{ $label }} @if ($required)<span class="text-destructive">*</span>@endif</span>
                        <input type="{{ $type }}" name="{{ $name }}" value="{{ old($name) }}" autocomplete="{{ $auto }}" @if ($required) required @endif @if ($name === 'phone') placeholder="03XX XXXXXXX" inputmode="tel" @endif
                               @class(['mk-input', 'border-destructive' => $quoteErrors && $errors->has($name)])>
                        @if ($quoteErrors && $errors->has($name))<span class="text-xs font-normal text-destructive">{{ $errors->first($name) }}</span>@endif
                    </label>
                @endforeach
                <label class="grid gap-1.5 text-sm font-medium">
                    <span>Institution type</span>
                    <select name="institution_type" class="mk-input">
                        <option value="">Select…</option>
                        @foreach ($types as $value => $label)<option value="{{ $value }}" @selected(old('institution_type') === $value)>{{ $label }}</option>@endforeach
                    </select>
                </label>
                <label class="grid gap-1.5 text-sm font-medium">
                    <span>Approx. students</span>
                    <input type="number" name="students_estimate" min="1" value="{{ old('students_estimate') }}" class="mk-input" inputmode="numeric">
                </label>
                <label class="grid gap-1.5 text-sm font-medium">
                    <span>Branches</span>
                    <input type="number" name="branches" min="1" value="{{ old('branches', 1) }}" class="mk-input" inputmode="numeric">
                </label>
            </div>
            <label class="grid gap-1.5 text-sm font-medium">
                <span>Anything we should know? (optional)</span>
                <textarea name="message" rows="3" class="mk-input min-h-20 py-2.5">{{ old('message') }}</textarea>
            </label>
            <div class="flex flex-col-reverse gap-3 pt-2 sm:flex-row sm:justify-end">
                <button type="button" data-quote-close class="h-11 rounded-xl border px-5 font-medium hover:bg-muted">Cancel</button>
                <button type="submit" class="mk-btn inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-primary px-6 font-medium text-primary-foreground shadow-lg shadow-primary/25 hover:bg-primary/90">Send request <x-icon name="send" class="size-4" /></button>
            </div>
        </form>
    </dialog>
</section>
