# TaleemERP — UI / UX Guidelines

> Phase 0 planning document

## 1. Design direction

Premium, calm, modern SaaS. Generous whitespace, soft elevation, rounded cards, crisp typography, one confident primary colour, clear status colours. Information-dense where staff work all day (tables, fee collection, marks entry) and spacious on dashboards and the public site. Never the "old school-ERP" look of grey grids and tiny fonts.

Default palette (editable by Super Admin): deep emerald primary (education + trust, works well with Pakistani audiences), indigo secondary, amber accent, slate neutrals. Default fonts: **Inter** (UI), **Plus Jakarta Sans** (headings), **Noto Nastaliq Urdu** (Urdu display), **Noto Naskh Arabic** (Urdu in PDFs). All self-hosted (no Google Fonts calls), WOFF2, subset, `font-display: swap`.

## 2. Design tokens (single source of truth)

All styling comes from CSS variables. Tailwind is configured to reference them, so components never contain raw hex values or pixel font sizes.

```css
:root {
  /* typography */
  --font-sans: "Inter", system-ui, sans-serif;
  --font-body: var(--font-sans);
  --font-heading: "Plus Jakarta Sans", var(--font-sans);
  --font-dashboard: var(--font-sans);
  --font-urdu: "Noto Nastaliq Urdu", serif;
  --text-base: 0.9375rem; --text-sm: 0.8125rem; --text-table: 0.875rem; --text-button: 0.875rem;
  --heading-scale: 1.25;           /* h1..h6 computed from base × scale^n */
  --font-weight-normal: 400; --font-weight-heading: 650;
  --line-height: 1.55; --letter-spacing: 0;
  /* colour (light) */
  --color-primary: 160 84% 30%; --color-primary-foreground: 0 0% 100%;
  --color-secondary: 239 60% 55%; --color-accent: 38 92% 50%;
  --color-background: 210 20% 98%; --color-foreground: 222 47% 11%;
  --color-card: 0 0% 100%; --color-border: 214 32% 91%;
  --color-sidebar: 222 47% 11%; --color-sidebar-foreground: 210 40% 96%;
  --color-header: 0 0% 100%;
  --color-success: 142 71% 36%; --color-warning: 38 92% 50%;
  --color-danger: 0 72% 51%;   --color-info: 199 89% 48%;
  /* shape & style */
  --radius: 0.75rem; --shadow-card: 0 1px 2px rgb(0 0 0 / .04), 0 4px 16px rgb(0 0 0 / .04);
  --button-style: solid; --card-style: elevated; --input-style: outline;
  /* motion */
  --ease-out: cubic-bezier(.22,1,.36,1); --dur-fast: 120ms; --dur: 200ms; --dur-slow: 320ms;
}
.dark { /* dark equivalents */ }
```

**Runtime overrides**: Super Admin settings are stored as JSON, compiled server-side into a small `<style id="tokens">` block in `<head>` (cached, versioned). Style variants (`--button-style: soft|solid|outline`, `--card-style: flat|bordered|elevated`, `--input-style: outline|filled|underline`) are applied as `data-*` attributes on `<html>` and matched by component CSS.

## 3. Appearance & Design Settings screen (Super Admin)

Layout: settings panel on the left (tabs: Typography · Colours · Components · Theme · Branding), **live preview** on the right.

| Group | Controls |
|---|---|
| Typography | Global, body, heading, dashboard font (select from bundled list + "custom font" upload of WOFF2 with licence confirmation); base size; heading scale; small, table, button sizes; weights; line height; letter spacing. |
| Colours | Primary, secondary, accent, background, sidebar, header, (advanced: success/warning/danger/info, borders) for light and dark; contrast checker shows WCAG AA pass/fail. |
| Components | Border radius slider, button style, card style, input style. |
| Theme | Light / dark / system default; allow users to toggle (yes/no). |
| Branding | Main, dark, light logo, favicon (with crop/preview). |

Preview renders real components (sidebar, header, stat cards, table, form, buttons, modal, chart, public hero) in an isolated container that receives the draft tokens. Buttons: **Preview** (apply to my session only), **Save changes** (new version, cache busted, applies to everyone), **Reset to defaults** (confirmation dialog), version history with rollback.

## 4. Layout system

- **Breakpoints**: `sm 640`, `md 768`, `lg 1024`, `xl 1280`, `2xl 1536`. Design and test from **360 px** upward.
- **App shell**: sidebar 264 px (collapsible to 72 px icon rail on desktop; off-canvas drawer with backdrop on < lg), sticky header (search, branch switcher, notifications, theme toggle, profile), content max-width 1440 px.
- **Page header**: title, breadcrumb, primary action on the right; on mobile the primary action becomes a floating button or a sticky bottom bar.
- **Grid**: 4/8/12 columns; stat cards 1 → 2 → 4 per row.

## 5. Components & behaviour

| Component | Rules |
|---|---|
| Buttons | Primary / secondary / ghost / danger; loading state with spinner and disabled; min height 40 px (44 px touch). |
| Forms | Labels above inputs; required marker; inline validation animates in (height + fade, 160 ms); server errors mapped to fields; first error scrolled into view; unsaved-changes guard. Long forms split into sections/steps (admission form = stepper on mobile). |
| Selects / Combobox | Radix-based, rendered in a portal (never clipped), searchable when > 8 options, keyboard navigable, full-screen sheet on mobile for long lists. |
| Modals | Centered on desktop, bottom sheet on mobile; focus trap; Esc closes; scale+fade in 200 ms; max-height with internal scroll. |
| Toasts | Sonner, top-right desktop / top-center mobile; success, error, warning, info; auto-dismiss 4 s (errors 7 s); action button support ("Undo", "View receipt"). |
| Confirmations | `confirm()` promise API; delete dialogs name the item and use danger styling; irreversible actions require typing the name (e.g. reverse payment). Never `window.alert/confirm`. |
| Tables | Server pagination, sorting, column visibility, sticky header, row actions in a dropdown; **on < md, rows become cards** showing 3–4 key fields + actions; horizontal scroll only for inherently wide grids (marks entry, attendance register) with sticky first column. |
| Empty states | Illustration/icon + one sentence + primary action. |
| Loading | Skeletons matching the final layout; never blank screens; optimistic UI for toggles. |
| Charts | Recharts in `ResponsiveContainer`; **bar thickness auto-adjusts**: `barSize = clamp(8, (containerWidth / dataPoints) × 0.55, 48)`, recalculated on resize; tooltips on tap; legends wrap; every chart has a table toggle where useful. |
| Status badges | Consistent colours: paid = success, partial = warning, unpaid/overdue = danger, draft = neutral. |
| Subscription banners | *Expiring*: red gradient card with animated flip/roll countdown (days·hours·minutes), "Renew now". *Grace*: sticky red bar on every page. Respect reduced-motion (static numbers). |

## 6. Motion

| Element | Animation |
|---|---|
| Dropdown / select / popover / tooltip | fade + 4 px translate + scale .98→1, 150 ms, `--ease-out`; origin-aware |
| Modal / sheet | backdrop fade 200 ms; panel scale/slide 220 ms |
| Sidebar | width/transform 240 ms; labels fade; mobile drawer slide |
| Page navigation | content area fade/slide 180 ms (layout stays mounted) |
| Tabs | sliding active indicator; panel crossfade |
| Cards | hover lift 2 px + shadow (desktop only) |
| Lists / search results | stagger fade-in 20 ms per item, max 10 items animated |
| Validation | error message expand + subtle shake on submit (once) |
| Numbers on dashboards | count-up on first load only |

Rules: animate `opacity` and `transform` only (GPU-friendly); no animation over 400 ms in workflows; `prefers-reduced-motion: reduce` disables non-essential motion; Motion library loaded lazily via `LazyMotion` to keep bundles small.

## 7. Partial updates (no full refresh)

After any create/update, only the affected UI updates: Inertia partial reloads (`only: [...]`), local state update from the response, or a targeted widget refetch. Example: collecting a fee updates the invoice rows, the student's balance badge and the "today's collection" stat — nothing else re-renders.

## 8. Mobile-specific screens

- **Attendance**: one student per row, large segmented buttons, sticky header with counts and Save button, works one-handed.
- **Fee collection**: search-first, student card, invoices as stacked cards, amount keypad-friendly input (`inputmode="decimal"`), sticky "Collect" bar.
- **Marks entry**: per-subject list view on mobile (student → marks input), grid on desktop.
- **Portals**: bottom tab navigation (Home, Attendance, Fees, Results, More).

## 9. Accessibility

WCAG 2.1 AA contrast (checked in Appearance screen), visible focus rings using `--color-primary`, labels for all inputs, ARIA from Radix, keyboard access for dialogs/menus/tables, touch targets ≥ 44 px, no information conveyed by colour alone (icons/text on badges).

## 10. Language & formatting

- English UI in Phase 1–12; strings in translation files (`lang/en`) so Urdu UI can be added later.
- Urdu content fields render with `dir="rtl"` and `--font-urdu`.
- Currency: `Rs 2,500` (PKR, no decimals unless needed). Dates: `09 Dec 2026` (configurable). Phones displayed `0300-1234567`.

## 11. Public website

Blade + Tailwind using the same tokens; hero with product screenshot mockups, subtle scroll-reveal animations (IntersectionObserver, CSS only), sticky header that condenses on scroll, mobile menu sheet, plan cards with "Request for Quote", fast LCP (< 2.5 s target on 4G), images in WebP/AVIF with `srcset`, lazy-loading below the fold.
