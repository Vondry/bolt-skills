---
name: bolt-tailwind-theme
description: >-
  Use this skill whenever setting up, extracting, or updating Tailwind CSS v4 design
  tokens, @theme configurations, font-face definitions, and repeating utility classes
  from handed-off designs (Figma, Penpot, or design specs) in Bolt CMS themes. Establishes
  WCAG AA contrast targets, fluid clamp() typography, Czech latin-ext font ranges, @source
  scanning safeguards, and the complete blueprint of cross-project repeating utility
  classes (wrapper, px-edge, py-section, btn variants, card, link-arrow, pagination,
  and .cms-redactor).
---

# Bolt CMS Tailwind Theme Tokens & Utilities Standard

In modern Bolt CMS frontend themes, [Tailwind CSS v4](https://tailwindcss.com) serves as the design token engine and utility vocabulary. Before any Twig templates or components are created, the CSS foundation must be systematically extracted from the design hand-off (Figma, Penpot, or design specs) and established inside `public/theme/<theme>/css/tailwind/index.css`.

This skill synthesizes the proven design token architecture, scanning rules, and repeating utility classes established across production Bolt CMS projects. The token **names** defined here are part of the Integration Contract (`WORKFLOWS.md`): `bolt-theme-init`'s baseline, `bolt-menu`, `bolt-theme-templates`, `bolt-cookie-consent` and `bolt-helper-pages` all use them, so keep the names and change only the values.

---

## 1. Core Architecture of `css/tailwind/index.css`

The theme entrypoint file `css/tailwind/index.css` is structured into five deterministic sections:

```text
css/tailwind/index.css
├── 1. Scanning Directives (@source)
│      ├── translations/ scanner
│      ├── config/bolt/menu.yaml scanner
│      └── SAFEGUARDS: ignore ../index.css output, README.md & helper-pages/
│
├── 2. Design Tokens (@theme static inline)
│      ├── Breakpoints (--breakpoint-menu, etc.)
│      ├── Layout & Header offsets (--spacing-header)
│      ├── Themed Surface & Ink scales (--color-canvas, --color-surface, --color-ink)
│      ├── Brand & Contrast Accent palettes (--color-accent, --color-brand)
│      ├── Dark Zone / Night palette (--color-night)
│      ├── Fluid Typography Curves (clamp formulas)
│      └── Keyframe Animations (fade-in, dialog, skeleton)
│
├── 3. Root Palette & Contrast Baseline (:root)
│      └── CSS variables with documented WCAG AA contrast ratios
│
├── 4. Base Layer Resets & Fonts (@layer base)
│      ├── Self-hosted Latin + Latin-ext WOFF2 font-faces (Czech glyphs)
│      ├── Sticky header anchor scroll offset (:where([id]))
│      ├── No double-tap zoom on links and buttons (touch-action)
│      └── Accessible focus-visible & text selection
│
└── 5. Repeating Utility Classes (@utility & @layer components)
       ├── Layout: .wrapper, .px-edge, .py-section, .no-scrollbar
       ├── Typography: .eyebrow, .eyebrow-rule, .mono, .badge, .tag
       ├── Buttons: .btn, .btn-primary, .btn-secondary, .btn-outline, .btn-on-accent
       ├── Cards & Links: .card, .link-arrow
       ├── Navigation & Pager: .pagination, .dropdown, .rotate-svg
       └── CMS Redactor Prose: .cms-redactor, .cms-article, .cms-redactor-on-accent
```

---

## 2. Scanning Directives & Compilation Safeguards

Tailwind CSS v4 replaces the v3 `content` array with `@source` directives. To ensure all classes are captured while preventing build loops, configure:

```css
@import 'tailwindcss';

/* 1. Scan the translation catalogs in the project root */
@source "../../../../../translations";

/* 2. Scan Bolt's menu configuration (classes of menu items) */
@source "../../../../../config/bolt/menu.yaml";

/* 3. CRITICAL SAFEGUARD: never scan the build output itself.
      css/index.css is the compiled file. Without this line every class that was ever
      generated would stay in the build forever. */
@source not "../index.css";

/* 4. Ignore documentation that mentions old class names */
@source not "../../README.md";

/* 5. Helper/error pages ship their own scoped styles — their one-off classes must not
      grow the main bundle (bolt-helper-pages) */
@source not "../../helper-pages";
```

---

## 3. Design Tokens Blueprint (`@theme static inline` & `:root`)

Configure tokens in `@theme static inline`:

* **`inline`** — utilities use the token's value directly. Tokens that point at a `:root` variable (`--color-ink: var(--ink)`) therefore follow that variable at runtime.
* **`static`** — every token is also emitted as a CSS variable (`--color-accent: …`) even when no utility uses it. Without it, Tailwind v4 emits only variables something references: a build where no CSS reads `var(--color-accent)` has no `--color-accent` at all (tested with Tailwind 4.3.3), and the helper pages' scoped styles — which are excluded from scanning and read `var(--color-accent)` — silently fall back to their hard-coded colours.

> [!NOTE]
> The values below are **neutral placeholders** (a slate/blue palette and the open-source fonts Source Serif 4, Source Sans 3 and JetBrains Mono) that already meet the WCAG AA rules of section 6. Replace every value with the one extracted from the design; keep the token **names** — the templates of `bolt-theme-init`, `bolt-menu`, `bolt-theme-templates`, `bolt-cookie-consent` and `bolt-add-language` use them.

→ [`examples/index.css`](examples/index.css), blocks `@theme static inline` and `:root`. What they define:

| Group | Tokens |
| :--- | :--- |
| Layout | `--breakpoint-2xs`, `-xs`, `-menu` (where the desktop bar replaces the burger menu), `-3xl`; `--spacing-header` (height of the sticky header, scroll margin of anchors) |
| Fonts | `--font-display`, `--font-body`, `--font-mono` |
| Surfaces and inks (through `:root`) | `--color-canvas`, `-surface`, `-surface-2`, `-ink`, `-ink-2`, `-ink-3`, `-stroke` |
| Brand | `--color-accent`, `-accent-hover`, `-accent-soft`, `-accent-ink`, `-accent-ink-2` |
| Night zone (footer, dark bands) | `--color-night`, `-night-deep`, `-night-stroke`, `-night-ink`, `-night-ink-2`, `-night-ink-3` |
| Type | `--text-hero`, `-section`, `-card` (fluid `clamp()`), `--text-micro`, `-meta`, `-body`, `-lead` (11 / 13 / 15 / 17 px) |
| Motion | `--ease-out-soft`, `--animate-fade-in`, `-dialog`, `-skeleton` with their keyframes |

### Tokens over arbitrary values
Templates use the token utilities (`rounded-card`, `text-meta`, `tracking-label`, `pt-page`), never the arbitrary form of the same value (`rounded-[var(--radius-card)]`, `text-[0.9375rem]`). When a value repeats in two or more templates with the same meaning, add it here as a token named by its role (`--tracking-label`, `--spacing-page`, `--text-page` with `--text-page--line-height`, `--breakpoint-3xs`) instead of repeating the arbitrary class. `bolt-theme-templates` checks it: the IDE's "can be written as" warning while editing, and `scripts/canonical-classes.mjs` (Tailwind's own `canonicalize`) in `verify.sh`, which also rewrites the templates with `--fix`. One-off design measurements stay arbitrary.

---

## 4. Self-Hosted Fonts with Czech Support (`unicode-range`)

Fonts are self-hosted in `public/theme/<theme>/css/fonts/`: loading them from Google Fonts sends every visitor's IP address to Google before any consent (GDPR), and late-loading fonts shift the layout (CLS).

Czech (**ě, š, č, ř, ž, ý, á, í, é, ů, ú, ň, ť, ď**) **requires** both the `Latin` and the `Latin-ext` range:

→ [`examples/fonts_snippet.css`](examples/fonts_snippet.css): the `latin` and the `latin-ext` `@font-face` of one family with their `unicode-range`; repeat the pair for each family. The offset of anchor targets and the focus ring are in the `@layer base` block of [`examples/index.css`](examples/index.css).

---

## 5. Blueprint of Recurring Utilities and Classes

These utilities and classes recur in every production theme and are the building blocks of the Twig components:

### A. Layout

→ [`examples/index.css`](examples/index.css): `wrapper` (centred, capped at the artboard width), `px-edge` (horizontal gutter), `py-section` (vertical rhythm), `no-scrollbar`, and the rule that lets two consecutive sections of one background share their vertical space.

### B. Typography, Labels and Annotations

→ [`examples/index.css`](examples/index.css): `eyebrow`, `.eyebrow-rule`, `mono`, `badge`, `tag`.

### C. Buttons and CTAs

→ [`examples/index.css`](examples/index.css): `btn` (base), `btn-primary`, `btn-secondary`, `btn-outline`, `btn-ghost`, and for dark bands `btn-on-accent`, `btn-on-accent-outline`.

### D. Cards and Interactive Links

→ [`examples/index.css`](examples/index.css): `card` (hairline border), `link-arrow` (the SVG arrow moves on hover, not with reduced motion).

### E. Bolt Pager Styling (`.pagination`)
Bolt's `{{ pager() }}` renders `<ul class="pagination">`:

→ [`examples/index.css`](examples/index.css): `.pagination`, with `li.active` / `[aria-current]` and the `li.disabled` gap marker of `components/ui/pagination.twig`.

### F. CMS Redactor Typography Wrapper (`.cms-redactor`)
Editors insert arbitrary HTML through Redactor (lists, quotes, headings). The `.cms-redactor` class scopes its styles:

→ [`examples/index.css`](examples/index.css): `.cms-redactor` / `.cms-article` (lists, links, headings, quotes, `pre`) and `.cms-redactor-on-accent` for dark backgrounds.

### G. Mobile Menu and Accordion Animation
Dropdown panels use `.dropdown` (`components/nav/dropdown.twig` of `bolt-menu`, the language switcher): `js/src/menu.ts` of `bolt-theme-init` animates their height between `0` and `scrollHeight` and toggles `aria-expanded` and `inert`. An arrow with `.rotate-svg` turns when its button has `aria-expanded="true"`.

→ [`examples/index.css`](examples/index.css): `.dropdown`, `.rotate-svg`, `[data-dropdown-toggle]`.

### H. Gallery Lightbox Caption (`.pswp__custom-caption`)
Every photo gallery opens in the PhotoSwipe 5 lightbox (`js/src/photoswipe.ts` of `bolt-theme-init`). Keep `@import '../../node_modules/photoswipe/dist/photoswipe.css';` right after `@import 'tailwindcss';`. The module registers a caption element filled from the slide's `.photoswipe-gallery__caption` (the image alt); style it with the night tokens so it stays readable over any photo:

→ [`examples/index.css`](examples/index.css): `.pswp__custom-caption`.

---

### I. Keyboard Focus Ring

`:focus-visible` draws `outline: 0.125rem solid var(--focus-ring, var(--color-accent))`, and the **zone** decides the colour: the children of `.bg-canvas` / `.bg-surface*` get the accent, the children of `.bg-night*` get `--color-night-ink`. The accent alone fails on dark bands (the placeholder palette: 2.66:1, WCAG 1.4.11 asks for 3:1). So components set no outline colour (`focus-visible:outline-accent`), and never `focus:outline-none` next to `focus-visible:outline-2`: in Tailwind v4 `outline-none` also switches off the style of `outline-2`, and no ring is drawn.

### J. Double-Tap Zoom on Controls

Quick repeated taps on a control — slider arrows above all — zoom the page on phones, because the browser reads them as a double-tap. Every theme sets this in `@layer base`:

```css
a, button, summary, label, input, select, textarea, [role="button"] {
    touch-action: manipulation;
}
```

Pinch zoom keeps working, so never replace this with `user-scalable=no` or `maximum-scale=1` in the viewport meta tag: those block zooming for people who need it (WCAG 1.4.4). Swiping is unaffected: a slider's track sets its own `touch-action`.

---

## 6. Extracting Tokens from a Design (Figma / Penpot / Pencil)

Work in this order:

1. **Header height (`--spacing-header`)**:
   - Measure the sticky navigation in the desktop and the mobile artboard. Set `--spacing-header` (e.g. `4.5rem`) and keep `:where([id]) { scroll-margin-top: var(--spacing-header); }` in the base layer.
2. **Colour scale and contrast (WCAG AA)**:
   - Surfaces: `--canvas`, `--surface`, `--surface-2`.
   - Text (inks): `--ink` (primary), `--ink-2` (secondary), `--ink-3` (annotations, labels).
   - **Contrast rule:** `--ink-3` needs at least **4.5:1** against `--canvas`, `--surface` **and** `--surface-2` (every surface text appears on). The same for `--night-ink-3` against `--night` and `--night-deep`. Borders of form fields use `border-ink-3`, not `border-stroke`: a hairline token is far below the 3:1 a field's edge needs.
   - `php scripts/check-contrast.php public/theme/<theme>/css/tailwind/index.css` computes the pairs; `verify.sh` step 6 runs it.
3. **Fluid type with `clamp()`**:
   - Scale smoothly between the mobile (e.g. 375px) and the desktop artboard (e.g. 1440px):
     $$\text{clamp}(\text{min}, \text{base} + \text{slope} \cdot \text{vw}, \text{max})$$
   - Example: a hero heading from 36px on mobile to 64px on desktop:
     `--text-hero: clamp(2.25rem, 1.5rem + 3vw, 4rem);`
4. **Self-hosted fonts (WOFF2)**:
   - Download the weights as WOFF2, including the Latin-ext files for Czech.
   - Put them in `public/theme/<theme>/css/fonts/` and add the `@font-face` rules with `unicode-range`.
5. **Build and verify**:
   - Run `npm run build:css` in the theme folder.
   - Run the verification:
     ```bash
     ./skills/bolt-tailwind-theme/scripts/verify.sh
     ```

---

## 7. Automated Verification (`scripts/verify.sh`)

The script checks:
1. `public/theme/<theme>/css/tailwind/index.css` exists.
2. The `@source` rules, including the safeguard against scanning the build output (`@source not "../index.css"`).
3. The `@theme` block, `--spacing-header` and the accent colours.
4. The anchor offset (`scroll-margin-top`).
5. The recurring utilities (`@utility wrapper`, `@utility btn`, `.cms-redactor`).
6. The contrast of the colour tokens (`scripts/check-contrast.php`): text inks and button labels below 4.5:1 fail; the accent as link text, focus rings and field borders below their minimum warn. The ring is read from the theme's own `:focus-visible` rule and every value its custom property gets, whatever its name. Reads hex, `rgb()` and `oklch()`.
7. The theme compiles with `@tailwindcss/cli` — into a temporary file, so the check never changes `css/index.css` — and the output defines `--color-accent` as a CSS variable (the helper pages read it).
