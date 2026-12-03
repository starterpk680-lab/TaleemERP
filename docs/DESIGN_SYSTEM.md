# Design System — Visual Tokens & Motion Guidelines

> Inspired by modern EdTech & SaaS interfaces (split-screen auth, crisp white/light-grey surfaces, Royal Blue/Violet/Cyan gradients, and Deep Navy authority).

---

## 1. Color Palette
- **Primary Deep Navy:** `#0F172A` (Sidebar dark accents, headings, authority surfaces)
- **Royal Blue:** `#2563EB` (Primary CTAs, active indicators, links)
- **Vibrant Violet:** `#6D28D9` (Gradients, feature highlights, analytics)
- **Cyan Accent:** `#06B6D4` (Subtle highlights, badges, secondary charts)
- **Surfaces:** `#FFFFFF` (Cards/Modals), `#F8FAFC` (App Canvas), `#F1F5F9` (Subtle dividers/hover)
- **Semantic:** Success `#10B981`, Warning `#F59E0B`, Danger `#EF4444`, Info `#0EA5E9`

## 2. Typography & Spacing
- **Font Family:** `Inter` (UI/Data), `Plus Jakarta Sans` (Headings), `Noto Nastaliq Urdu` (Strictly scoped to Paper Generator Urdu RTL blocks).
- **Radius:** `rounded-xl` (`12px`) for cards/modals, `rounded-lg` (`8px`) for inputs/buttons.
- **Shadows:** Soft layered elevation (`0 4px 20px -2px rgba(15, 23, 42, 0.06)`).

## 3. Centralized Dynamic Logo Component (`<BrandLogo />`)
- Fetches `platform_name`, `logo_url?v=logo_version`, and `favicon_url` from `BrandingContext`.
- Uses `object-contain` inside a flexible height-constrained container (`h-8` to `h-12` depending on placement) so wide or square logos never break sidebars, headers, or PDFs.
- Falls back cleanly to a stylized monogram + `platform_name` if no image is uploaded yet.

## 4. Animation Timing (Respects `prefers-reduced-motion`)
- **Hover:** `150–200ms` (`ease-out`)
- **Dropdowns:** `200–250ms`
- **Modals / Drawers:** `250–350ms` (zoom + fade + backdrop blur)
- **Sidebar / Tabs:** `250–300ms`
- **Page Transitions:** `300–400ms`
