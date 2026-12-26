/*
 * Public homepage behaviour. Plain TypeScript (no framework) so the page is
 * interactive almost immediately; the React charts and the animated wordmark
 * are loaded lazily only when they come into view.
 */
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const $ = <T extends Element = HTMLElement>(sel: string, root: ParentNode = document) => root.querySelector<T>(sel);
const $$ = <T extends Element = HTMLElement>(sel: string, root: ParentNode = document) => Array.from(root.querySelectorAll<T>(sel));

/* ---------- Sticky header ---------- */
const header = $('#site-header');
const onScroll = () => header?.classList.toggle('is-scrolled', window.scrollY > 8);
window.addEventListener('scroll', onScroll, { passive: true });
onScroll();

/* ---------- Desktop dropdowns ---------- */
const dropdowns = $$('[data-dropdown]');
const closeAll = (except?: Element) =>
    dropdowns.forEach((d) => {
        if (d === except) return;
        d.classList.remove('is-open');
        $('button', d)?.setAttribute('aria-expanded', 'false');
    });

dropdowns.forEach((dd) => {
    const button = $<HTMLButtonElement>('button', dd)!;
    let timer: number | undefined;
    const open = () => {
        closeAll(dd);
        dd.classList.add('is-open');
        button.setAttribute('aria-expanded', 'true');
    };
    const close = () => {
        dd.classList.remove('is-open');
        button.setAttribute('aria-expanded', 'false');
    };

    button.addEventListener('click', () => (dd.classList.contains('is-open') ? close() : open()));
    if (window.matchMedia('(hover: hover)').matches) {
        dd.addEventListener('pointerenter', () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(open, 60);
        });
        dd.addEventListener('pointerleave', () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(close, 160);
        });
    }
    dd.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            close();
            button.focus();
        }
        if (e.key === 'ArrowDown' && document.activeElement === button) {
            e.preventDefault();
            open();
            $<HTMLAnchorElement>('[role="menuitem"]', dd)?.focus();
        }
    });
    $$('a', dd).forEach((a) => a.addEventListener('click', close));
});
document.addEventListener('click', (e) => {
    if (!(e.target as Element).closest('[data-dropdown]')) closeAll();
});

/* ---------- Mobile menu ---------- */
const toggle = $<HTMLButtonElement>('#mobile-toggle');
const mobile = $('#mobile-menu');
const setMenu = (open: boolean) => {
    header?.classList.toggle('menu-open', open);
    toggle?.setAttribute('aria-expanded', String(open));
    toggle?.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    mobile?.setAttribute('aria-hidden', String(!open));
    mobile?.toggleAttribute('inert', !open);
    document.documentElement.style.overflow = open ? 'hidden' : '';
};
toggle?.addEventListener('click', () => setMenu(!header?.classList.contains('menu-open')));
mobile?.addEventListener('click', (e) => {
    if ((e.target as Element).closest('a')) setMenu(false);
});
document.addEventListener('keydown', (e) => e.key === 'Escape' && setMenu(false));
window.matchMedia('(min-width: 1024px)').addEventListener('change', (m) => m.matches && setMenu(false));

$$('[data-mobile-group]').forEach((group) => {
    const btn = $<HTMLButtonElement>('button', group)!;
    const panel = $('.mk-collapse', group)!;
    btn.addEventListener('click', () => {
        const open = !group.classList.contains('is-open');
        group.classList.toggle('is-open', open);
        panel.classList.toggle('is-open', open);
        btn.setAttribute('aria-expanded', String(open));
    });
});

/* ---------- FAQ accordion ---------- */
$$('[data-accordion] button[aria-controls]').forEach((btn) => {
    btn.addEventListener('click', () => {
        const panel = document.getElementById(btn.getAttribute('aria-controls')!);
        const open = btn.getAttribute('aria-expanded') !== 'true';
        btn.setAttribute('aria-expanded', String(open));
        panel?.classList.toggle('is-open', open);
    });
});

/* ---------- Solution tabs (keyboard accessible, deep-linkable) ---------- */
const tabs = $$<HTMLButtonElement>('[role="tab"]');
const selectTab = (tab: HTMLButtonElement, focus = false) => {
    tabs.forEach((t) => {
        const selected = t === tab;
        t.setAttribute('aria-selected', String(selected));
        t.tabIndex = selected ? 0 : -1;
        document.getElementById(t.getAttribute('aria-controls')!)?.classList.toggle('mk-panel-hidden', !selected);
    });
    if (focus) tab.focus();
};
tabs.forEach((tab, i) => {
    tab.addEventListener('click', () => selectTab(tab));
    tab.addEventListener('keydown', (e) => {
        const next = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
        if (next) {
            e.preventDefault();
            selectTab(tabs[(i + next + tabs.length) % tabs.length], true);
        }
    });
});
const openSolutionFromHash = (hash: string) => {
    const tab = tabs.find((t) => `#${t.getAttribute('aria-controls')}` === hash);
    if (tab) {
        selectTab(tab);
        document.getElementById('solutions')?.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth' });
        return true;
    }
    return false;
};
document.addEventListener('click', (e) => {
    const a = (e.target as Element).closest<HTMLAnchorElement>('a[href^="#solution-"]');
    if (a && openSolutionFromHash(a.getAttribute('href')!)) {
        e.preventDefault();
        history.replaceState(null, '', a.getAttribute('href'));
    }
});
if (location.hash) openSolutionFromHash(location.hash);
window.addEventListener('hashchange', () => openSolutionFromHash(location.hash));

/* ---------- Reveal on scroll ---------- */
const revealAll = () => $$('.reveal').forEach((el) => el.classList.add('in'));
if (reduceMotion || !('IntersectionObserver' in window)) {
    revealAll();
} else {
    const io = new IntersectionObserver(
        (entries) =>
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('in');
                    io.unobserve(entry.target);
                }
            }),
        { threshold: 0.12, rootMargin: '0px 0px -40px 0px' },
    );
    $$('.reveal').forEach((el) => io.observe(el));
    // Never leave content hidden (printing, screenshots, unusual browsers).
    window.addEventListener('beforeprint', revealAll);
}

/* ---------- Request-a-quote dialog (plan pre-selected) ---------- */
const quote = $<HTMLDialogElement>('#quote-dialog');
if (quote) {
    const planInput = $<HTMLInputElement>('[data-quote-plan]', quote);
    const planLabel = $('[data-quote-plan-label]', quote);
    let opener: HTMLElement | null = null;
    const openQuote = (btn?: HTMLElement) => {
        opener = btn ?? null;
        if (btn && planInput) {
            planInput.value = btn.dataset.plan ?? '';
            if (planLabel) planLabel.textContent = btn.dataset.planName ? `Plan: ${btn.dataset.planName}.` : 'Tell us about your institution.';
        }
        quote.showModal();
        $<HTMLInputElement>('input:not([type=hidden]):not([tabindex="-1"])', quote)?.focus();
    };
    $$('[data-quote-open]').forEach((btn) => btn.addEventListener('click', () => openQuote(btn)));
    $$('[data-quote-close]', quote).forEach((btn) => btn.addEventListener('click', () => quote.close()));
    quote.addEventListener('click', (e) => e.target === quote && quote.close()); // click on backdrop
    quote.addEventListener('close', () => opener?.focus());
    if (quote.hasAttribute('data-open-on-load')) openQuote();
}

/* ---------- Contact form: bring it into view ---------- */
// After sending (thank-you box) or with errors (cursor in the first field to fix), and on phones
// when the Contact page opens, so the form is seen without scrolling past the page header.
{
    const box = document.getElementById('contact-form');
    if (box) {
        const invalid = box.querySelector<HTMLElement>('[aria-invalid="true"]');
        const onPhone = window.matchMedia('(max-width: 1023px)').matches;
        const asked = location.hash === '#contact' || location.hash === '#contact-form';
        if (invalid || box.querySelector('[data-contact-sent]') || asked || (onPhone && !location.hash && box.hasAttribute('data-focus-on-phone'))) {
            box.scrollIntoView({ block: 'start' });
            if (invalid) {
                // After the browser's own jump to #contact-form (on load), which would take the cursor away again.
                const place = () => setTimeout(() => invalid.focus({ preventScroll: true }), 60);
                if (document.readyState === 'complete') place();
                else window.addEventListener('load', place, { once: true });
            }
        }
    }
}

/* ---------- Lazy islands: charts + wordmark (React, loaded on demand) ---------- */
const lazyMount = (selector: string, load: () => Promise<unknown>, ahead = 300) => {
    const el = $(selector);
    if (!el) return;
    const io = new IntersectionObserver(
        (entries) => {
            if (entries.some((e) => e.isIntersecting)) {
                io.disconnect();
                void load();
            }
        },
        { rootMargin: `${ahead}px 0px` },
    );
    io.observe(el);
};
lazyMount('[data-chart]', () => import('./home-charts').then((m) => m.mountCharts()));
// Earlier than the others: it takes the place of a plain list, which nobody should see happen.
lazyMount('[data-app-showcase]', () => import('./app-showcase').then((m) => m.mountAppShowcase()), 900);
lazyMount('[data-wordmark]', () => import('./home-wordmark').then((m) => m.mountWordmark()));
