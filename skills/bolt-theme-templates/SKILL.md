---
name: bolt-theme-templates
description: >-
  Use this skill whenever building, extending, or reviewing Bolt CMS Twig templates with
  Tailwind CSS v4 under the Component / Container / Page architecture: the pure UI component
  library (button, badge, card, picture with PhotoSwipe, breadcrumbs, pagination for pager(),
  empty state, section header), smart containers (contact section/banner, featured products),
  page orchestrators per ContentType with page-scoped components, the search results page every
  Bolt site serves at /search (in the theme's design, verified live: results with HTTP 200 and the
  locale kept), their translation catalogs (written by hand: the translator's auto-add off and its
  units removed), escaping of record values in attributes, and automated verification (layout contract, purity,
  translation traps, undefined classes, lint, search, rel="noopener noreferrer" on links that
  open a new tab).
---

# Bolt CMS Theme Templates (`bolt-theme-templates`)

This skill establishes the production implementation standards, folder organization, and automated verification runbook for building Twig templates with Tailwind CSS v4 in Bolt CMS. It follows the **Integration Contract** in `WORKFLOWS.md`: every page extends `partials/_master.twig` (created by `bolt-theme-init`) and fills `{% block main %}`; classes use the design tokens of `bolt-tailwind-theme`; links go through `locale_link()`; visible strings are translation keys.

---

## 1. Architectural Principles: Component / Container / Page

Bolt CMS themes in this repository follow a strict three-tier architecture:

```mermaid
flowchart TD
    subgraph Pages ["Tier 3: Page Orchestrators (pages/)"]
        direction TB
        PageList["pages/product/product.twig<br/>(Listing page)"]
        PageRecord["pages/product/product.record.twig<br/>(Record detail)"]
        PageHome["pages/homepage/homepage.twig<br/>(Homepage)"]
        PageScopedComp["pages/product/components/spec-table.twig<br/>pages/product/components/stock-badge.twig<br/>pages/homepage/components/hero.twig, hero-metrics.twig<br/>(Page-scoped components)"]
    end

    subgraph Containers ["Tier 2: Smart Containers (containers/)"]
        direction TB
        ContHeader["containers/header/_menu.twig<br/>(bolt-menu: menu_array('main'))"]
        ContFooter["containers/footer/_footer.twig<br/>(bolt-menu: menu_array('footer'))"]
        ContContact["containers/contact/_contact-section.twig<br/>containers/contact/_contact-banner.twig<br/>(theme.yaml contacts)"]
        ContFeatured["containers/products/_featured-products.twig<br/>(setcontent products)"]
    end

    subgraph Components ["Tier 1: Pure Components (components/ui/)"]
        direction TB
        CompBtn["button.twig"]
        CompBadge["badge.twig"]
        CompPic["picture.twig"]
        CompCard["card.twig"]
        CompBreadcrumb["breadcrumbs.twig"]
        CompPagination["pagination.twig (pager template)"]
        CompEmpty["empty-state.twig"]
        CompHeader["section-header.twig"]
    end

    PageHome --> ContFeatured
    PageHome --> ContContact
    PageList --> CompCard
    PageList --> CompPagination
    PageList --> CompEmpty
    PageList --> CompHeader
    PageRecord --> ContContact
    PageRecord --> PageScopedComp
    PageRecord --> CompPic
    PageRecord --> CompBreadcrumb
    ContFeatured --> CompCard
    ContContact --> CompBtn
    CompCard --> CompPic
    CompCard --> CompBadge
    CompHeader --> CompBtn
```

---

### Tier 1: Pure Presentational Components (`components/`)
* **Strict Rule: ZERO `setcontent`**: Pure components **never** query the database, invoke `setcontent`, or read global request state directly.
* **Pure Props Interface**: All data must be passed in via arguments/parameters (`{ title, href, image, class, ... }`).
* **Composability**: Pure components can reuse and compose other pure components (e.g. `card.twig` composes `picture.twig` and `badge.twig`).
* **Deterministic & Reusable**: Can be rendered in any context, storybook, or test harness without requiring database fixtures.

### Tier 2: Smart Data Containers (`containers/`)
* **Data Retrieval**: Reusable sections that query data via `{% setcontent %}`, `menu_array()`, or settings from `theme.yaml` (`config.get('theme/...')`).
* **Section Encapsulation**: Designed as reusable blocks across multiple pages (e.g. `containers/header/_menu.twig`, `containers/footer/_footer.twig`, `containers/contact/_contact-section.twig`, `containers/products/_featured-products.twig`, `containers/gallery/_grid.twig`).
* **Delegation**: Containers handle data fetching and layout structure, delegating individual element rendering down to pure components.
* **Extensibility**: Containers can wrap slots or extend other containers.

### Tier 3: Page Orchestrators (`pages/`)
* **ContentType Binding**: Linked directly to Bolt ContentTypes or static routes:
  - Listing page: `pages/<contenttype>/<contenttype>.twig` (e.g. `pages/product/product.twig`)
  - Single record detail: `pages/<contenttype>/<contenttype>.record.twig` (e.g. `pages/product/product.record.twig`)
  - Homepage: `pages/homepage/homepage.twig` (bound by the root `index.twig`)
  - Bind with `listing_template` / `record_template` in `contenttypes.yaml`, either directly (`pages/product/product.twig`) or through a one-line root entrypoint (`product.twig` → `{% extends 'pages/product/product.twig' %}`).
* **Layout**: Every page `{% extends 'partials/_master.twig' %}` and fills `{% block main %}` (overriding `{% block seo %}` / `{% block head %}` only when needed).
* **Strict Rule: ZERO Raw HTML (or near-zero)**: Pages should not write extensive raw HTML markup. A page template's sole responsibility is orchestrating containers and pure components, mapping record fields, and passing data down. Layout wrappers (`wrapper px-edge`, a grid `<ul>`) are acceptable; anything reusable moves to a component; any query moves to a container.
* **Page-Scoped Components**: When a component is unique to a single page and never used elsewhere (e.g. `pages/product/components/spec-table.twig` or `pages/homepage/components/hero.twig`), it lives in a `components/` subfolder inside that page folder.

---

## 2. Directory Structure of a Compliant Theme

```text
public/theme/<theme_name>/
├── components/                       # Tier 1: Pure presentational components
│   ├── brand/
│   │   └── logo.twig                 # bolt-menu
│   ├── nav/                          # bolt-menu: item.twig, dropdown.twig
│   └── ui/                           # this skill
│       ├── badge.twig
│       ├── breadcrumbs.twig
│       ├── button.twig
│       ├── card.twig
│       ├── empty-state.twig
│       ├── pagination.twig           # template for Bolt's pager()
│       ├── picture.twig
│       └── section-header.twig
├── containers/                       # Tier 2: Smart layout containers
│   ├── contact/
│   │   ├── _contact-banner.twig      # compact CTA banner
│   │   └── _contact-section.twig     # full contact section (#kontakt)
│   ├── footer/
│   │   └── _footer.twig              # bolt-menu
│   ├── header/
│   │   └── _menu.twig                # bolt-menu
│   └── products/
│       └── _featured-products.twig   # catalog sites
├── pages/                            # Tier 3: Page orchestrators
│   ├── homepage/
│   │   ├── components/
│   │   │   ├── hero.twig             # Page-scoped component
│   │   │   └── hero-metrics.twig     # Page-scoped component
│   │   └── homepage.twig
│   ├── product/                      # catalog sites
│   │   ├── components/
│   │   │   ├── spec-table.twig       # Page-scoped component
│   │   │   └── stock-badge.twig      # Page-scoped component
│   │   ├── product.record.twig       # Record detail orchestrator
│   │   └── product.twig              # Listing orchestrator
│   └── search/                       # every site: Bolt serves /search and /{_locale}/search
│       ├── components/
│       │   ├── search-form.twig      # Page-scoped component (submits to the current locale)
│       │   └── search-result.twig    # Page-scoped component
│       └── search.twig               # Search results orchestrator (root search.twig extends it)
├── partials/                         # Layout shell and shared partials
│   ├── _master.twig                  # bolt-theme-init: blocks seo, head, header, main, footer, scripts
│   ├── _cookie-banner.twig           # bolt-cookie-consent
│   ├── _consent-mode.twig            # bolt-cookie-consent
│   └── _locale-switcher.twig         # bolt-add-language
├── helper-pages/                     # bolt-helper-pages (404/403/500/503)
├── static-pages/                     # pages served by TemplateController routes
├── css/
│   ├── tailwind/
│   │   └── index.css                 # Tailwind v4 source (@source, @theme inline tokens, utilities)
│   └── index.css                     # build output (never edit)
└── js/
    └── src/                          # TypeScript modules (Rollup bundle → js/app.js)
```

---

## 3. Implementation Blueprint & Examples

The templates live in [`examples/`](examples/) and `scaffold.sh` copies them. Each file starts with a comment that lists its props, rules and translation keys: read it before you call or change the component.

All examples use the token names of `bolt-tailwind-theme` (`canvas`, `surface`, `surface-2`, `ink`, `ink-2`, `ink-3`, `stroke`, `accent*`, `night*`, text sizes `hero` / `section` / `card` / `lead` / `body` / `meta` / `micro`) and its utilities (`wrapper`, `px-edge`, `py-section`, `card`, `eyebrow`, `link-arrow`, `pagination`, `cms-redactor`). Status colours (`emerald`, `amber` in the badge and stock badge) are Tailwind defaults used on purpose.

**Links that open a new tab.** Every `<a target="_blank">` carries `rel="noopener noreferrer"`: `noopener` keeps the opened page from reaching this one through `window.opener` (and redirecting it, the "tabnabbing" attack), and `noreferrer` keeps the page's URL out of the `Referer` header sent to the other site. This covers external links in templates, components (the button sets it for every external `href`), page-scoped components and the macros of `bolt-theme-init` (`linkAttributes`), attributes passed to components (`attrs: { target: '_blank', rel: 'noopener noreferrer' }`), targets printed by a macro and links inside translations. The one exception is the author credit to `tvondracek.cz` in the footer (`bolt-menu`): `rel="noopener"` only, so the portfolio sees which sites its visitors come from. Do not use `target="_blank"` on the site's own pages. `verify.sh` step 12 checks the templates and the translation catalogs.

### A. Pure Button Component (`components/ui/button.twig`)

→ [`examples/components/ui/button.twig`](examples/components/ui/button.twig)

### B. Pure Card Component (`components/ui/card.twig`)
The stretched link (`absolute inset-0` on the title link) makes the whole card clickable; `relative` on `<article>` keeps the overlay inside the card.

→ [`examples/components/ui/card.twig`](examples/components/ui/card.twig)

### C. Pure Picture Component (`components/ui/picture.twig`)
Dimensions come from the media library first (`image|media`), then from `image_dimensions()` (`bolt-runtime-extensions`) for images without a media entry. With `pswp: true` the picture is rendered as a PhotoSwipe slide link (`a.photoswipe-gallery__link` with `data-pswp-width` / `data-pswp-height`) — wrap the pictures of one gallery in `<div class="photoswipe-gallery">` (`js/src/photoswipe.ts`).

Every photo gallery opens in this lightbox, also when the design shows none (a static design has no click state). Every gallery container carries the lightbox's UI labels from the translation catalog — PhotoSwipe's own are English — through one include, so all galleries on all pages say the same: `<div class="photoswipe-gallery …" {{ include('components/ui/lightbox-labels.twig') }}>`. It renders `data-pswp-close-title` (`gallery.close`), `data-pswp-zoom-title` (`gallery.zoom`), `data-pswp-arrow-prev-title` (`gallery.previous`), `data-pswp-arrow-next-title` (`gallery.next`) and `data-pswp-error-msg` (`gallery.error`); never type the attributes into a template. `verify.sh` fails on a gallery container without them. Put the alt text in a hidden `.photoswipe-gallery__caption` inside the link to show it as the lightbox caption; a link whose image has no alt gets `aria-label="{{ __('gallery.open_photo', { '%index%': loop.index }) }}"`. Galleries with their own tile layout (2×2 first tile, fixed row heights) keep the same contract on their own `<a>` tiles instead of `picture.twig`.

→ [`examples/components/ui/picture.twig`](examples/components/ui/picture.twig)

### D. Pagination for Bolt's `pager()` (`components/ui/pagination.twig`)
Bolt 6 listings receive `records` as a Pagerfanta object (`haveToPaginate`, `currentPage`, `nbPages`, `hasPreviousPage`, `previousPage`, …). Bolt's `pager()` function renders a template with `records`, `route`, `routeParams`, `surround` and `class`; this component is such a template:
```twig
{{ pager(records, template = 'components/ui/pagination.twig') }}
```

→ [`examples/components/ui/pagination.twig`](examples/components/ui/pagination.twig)

### E. Pure Section Header (`components/ui/section-header.twig`)

→ [`examples/components/ui/section-header.twig`](examples/components/ui/section-header.twig)

### F. Badge, Breadcrumbs, Empty State

→ [`examples/components/ui/badge.twig`](examples/components/ui/badge.twig)

→ [`examples/components/ui/breadcrumbs.twig`](examples/components/ui/breadcrumbs.twig)

→ [`examples/components/ui/empty-state.twig`](examples/components/ui/empty-state.twig)

### G. Smart Contact Containers (`containers/contact/`)

→ [`examples/containers/contact/_contact-section.twig`](examples/containers/contact/_contact-section.twig)

→ [`examples/containers/contact/_contact-banner.twig`](examples/containers/contact/_contact-banner.twig)

### H. Smart Featured Products Container (`containers/products/_featured-products.twig`)
The homepage stays free of `setcontent`: the query lives in this container.

→ [`examples/containers/products/_featured-products.twig`](examples/containers/products/_featured-products.twig)

### I. Homepage Orchestrator & Page-Scoped Components (`pages/homepage/`)

→ [`examples/pages/homepage/homepage.twig`](examples/pages/homepage/homepage.twig)

→ [`examples/pages/homepage/components/hero.twig`](examples/pages/homepage/components/hero.twig)

→ [`examples/pages/homepage/components/hero-metrics.twig`](examples/pages/homepage/components/hero-metrics.twig)

### J. Listing Page Orchestrator (`pages/product/product.twig`)

→ [`examples/pages/product/product.twig`](examples/pages/product/product.twig)

### K. Record Detail Orchestrator (`pages/product/product.record.twig`)

→ [`examples/pages/product/product.record.twig`](examples/pages/product/product.record.twig)

### L. Page-Scoped Product Components (`pages/product/components/`)

→ [`examples/pages/product/components/stock-badge.twig`](examples/pages/product/components/stock-badge.twig)

→ [`examples/pages/product/components/spec-table.twig`](examples/pages/product/components/spec-table.twig)

---

### M. Search Results Page (`pages/search/`) — every site

Bolt registers `/search` and `/{_locale}/search` on **every** site (GET and POST; the term comes from `searchTerm`, `search` or `q`) and searches every ContentType with `searchable: true`. The design does not have to show a search box for visitors, bots and scanners to reach it, so every theme ships a search page built from the `bolt-tailwind-theme` tokens, and `verify.sh` proves it returns results.

Bolt picks the template in this order: `search_results_template` in `theme.yaml`, then in `config/bolt/config.yaml` (default `search.twig`), then `listing_template`. When none fits, the page answers 500 or renders the listing template without a form. `scaffold.sh` installs the three files below and the root entrypoint `search.twig` (`{% extends 'pages/search/search.twig' %}`), which matches Bolt's default.

Rules the example follows (and `verify.sh` step 11 checks):
- **Results stay in the visitor's locale.** The form submits to the current route (`search` or `search_locale` with its `_locale`), never to `path('search')`, which is always the default locale. A header search box outside the search page passes `action: path('search_locale', { _locale: app.request.locale })` on secondary locales.
- **The term is escaped exactly once, where it is printed.** Bolt runs the term through its HTML cleaner, which keeps the allowed tags (`<b>`, `<img>`, `<a>` …). `{{ __(…) }}` printed directly is not escaped, so there the parameter is `searchTerm|e` (the `<title>`). A `__()` result passed to a component is a plain string that the component escapes (`section-header`'s `typo()`, `empty-state`), so there the parameter is the plain term — `|e` would show `&lt;b&gt;` and `&amp;amp;`. A component that prints a parameter with `|raw` needs the `|e` again.
- **Result pages are `noindex, follow`** and have their own `<title>`.
- **Counts use plural rules**, not „Nalezeno: %count%“: with a `%count%` parameter, Symfony reads a leading `Word:` as a plural-form label and prints only the number.

→ [`examples/pages/search/search.twig`](examples/pages/search/search.twig)

→ [`examples/pages/search/components/search-form.twig`](examples/pages/search/components/search-form.twig)

→ [`examples/pages/search/components/search-result.twig`](examples/pages/search/components/search-result.twig)

---

## 4. Translations

Every visible string is a dotted translation key (`products.title`, `card.read_more`, `contact.title`, `a11y.breadcrumbs`, …). `examples/translations.cs.xlf` and `examples/translations.en.xlf` contain all units these templates use (XLIFF 2.0, Czech defaults and English). Merge them into each catalog of the project:

```bash
php vendor/tomvondracek/bolt-skills/scripts/merge-xliff.php \
    vendor/tomvondracek/bolt-skills/skills/bolt-theme-templates/examples/translations.cs.xlf translations/messages.cs.xlf
php vendor/tomvondracek/bolt-skills/scripts/merge-xliff.php \
    vendor/tomvondracek/bolt-skills/skills/bolt-theme-templates/examples/translations.en.xlf translations/messages.en.xlf
```

The helper only adds missing units (by key) and never changes existing translations. For other locales, merge the English catalog into `messages.<locale>.xlf` and translate the targets.

> [!WARNING]
> Do not write `__('key')|default('Text')`. The translator returns the key itself when a translation is missing, so the default never renders and the page shows `key`. Add the key to every catalog instead (the verification script reports this pattern).

### Escaping: parameters of a printed `__()`

Bolt registers `__()` as HTML-safe, so `{{ __('key', { '%name%': value }) }}` prints the translation **and its parameters** without escaping. A parameter that comes from a record, a `theme.yaml` value or the request would turn its markup into markup on the page — stored XSS as soon as editors fill it (a privacy ContentType instead of `theme.yaml`, a record field). Escape every parameter of a `__()` that is printed directly:

```twig
{{ __('cookie.recipients', { '%providers%': providers|join(', ')|e }) }}
{{ __('legal.adr', { '%body%': (adr_name is iterable ? adr_name[locale] : adr_name)|e }) }}
```

* Wrap expressions with `??` or `? :` in parentheses before `|e` — a filter binds tighter than both.
* No `|e` on numbers (`items|length`, `records.nbResults`) and on a macro's output (`privacy_ui.date(value)`): the macro already escapes its values, and `|e` on its result would escape them twice.
* A `__()` that is not printed directly — assigned with `set`, passed to a component or an include — is a plain string the component escapes when it prints it; `|e` there shows `&amp;` (the search page's term, section 3 M).
* Translation texts themselves stay plain text: no HTML entities or tags in the catalogs.

`verify.sh` step 13 (`scripts/check-trans-params.php`) fails on a parameter of a printed `__()` without `|e`.

### Escaping: record values in attributes

Twig's autoescape is all the escaping a template needs — no custom filter — as long as the value reaches it as plain text. Three cases print markup into an attribute instead:

* **A text field Bolt prints as HTML.** Bolt's default for `text` and `textarea` is `allow_html: true` + `sanitise: true`: the value arrives as HTMLPurifier output marked safe, which Twig never escapes, and the cleaner leaves `"` alone. `alt="{{ item.title }}"` breaks at the first quote in the title (`Restaurace "U Lípy"`), and an editor can append attributes. `|e` or `|striptags` close the hole but print `A &amp; B`, because the cleaner already encoded the `&`. Fix the field, not the template: plain-text fields (titles, names, URLs, phones, captions) declare `allow_html: false` + `sanitise: false` (`bolt-contenttypes` rule 7), and `alt="{{ item.title }}"` is then correct as written. A field that really holds markup (a Redactor text) and must still appear in an attribute — a tooltip, an `alt` fallback — goes through `{{ value|striptags|replace({'"': '&quot;'})|raw }}`: the cleaner has run on output, `striptags` leaves no tag, the only character that could end the attribute is replaced, and entities such as `&nbsp;` display as they should.
* **Bolt's HTML-safe filters.** `|title`, `|excerpt` and `|plaintext` return text Bolt marks safe without escaping it. Between tags that is their purpose; in an attribute end them with `|e`:

  ```twig
  alt="{{ (record|image).alt|default(record|title|e) }}"
  ```
* **A field used as a URL.** Escaping keeps the `"` in, not a `javascript:` URL (the field's `pattern: url` is checked only in the browser). Print an editor's URL only after Twig's own `matches` test:

  ```twig
  {% if sponsor.sponsor_url matches '{^https?://}i' %}
      <a href="{{ sponsor.sponsor_url }}" target="_blank" rel="noopener noreferrer">{{ sponsor.title }}</a>
  {% endif %}
  ```

  Use `'{^(https?://|mailto:|tel:)}i'` for a field that may hold an e-mail or phone link. Links built by Twig (`locale_link()`, `path()`, `tel:{{ phone }}` with a fixed scheme) need no check.

`verify.sh` step 14 (`scripts/check-attribute-values.php`) reads the field definitions from `contenttypes.yaml`: it fails on an HTML field printed into an attribute, on `|title` / `|excerpt` / `|plaintext` without a final `|e` there, and on a field that starts an `href` / `src` without a `matches` / `starts with` check of the same value in that template; it warns on `|e` / `|striptags` applied to an HTML field (`&amp;` on the page). It also fails on a plain-text field printed with `|raw` anywhere (never cleaned — the editor's markup on the page) and warns when one is passed to a variable some template prints with `|raw`.

### Catalogs are written by hand

Bolt's stock `config/packages/translation.yaml` enables php-translation's `auto_add_missing_translations`. Wherever Symfony's profiler runs — `dev`, and functional tests — it stores every text the translator could not find as a new unit of `translations/<domain>.<locale>.xlf` at the end of the request: admin flash messages, form labels, Bolt's own strings, names an editor typed. The units get committed with the next change. Each stores what the translator returned — the text itself, or the text with its placeholders already filled in (`Limit the length to %s characters` → `… to 255 characters`), which freezes one request's values into every later page. Turn it off:

```yaml
# config/packages/translation.yaml
translation:
  auto_add_missing_translations:
    enabled: false
    config_name: site
```

Then remove the units it already wrote:

```bash
php vendor/tomvondracek/bolt-skills/scripts/clean-xliff.php --dry-run translations   # list them
php vendor/tomvondracek/bolt-skills/scripts/clean-xliff.php translations             # remove them
```

The script removes every unit whose target equals its source (or the source with its placeholders filled in). It keeps — and lists — such a unit when another catalog in `translations/` translates the same key differently, because there the identical unit stops the fallback locale's text from showing. A missing translation is added by hand to every catalog (`merge-xliff.php` for a skill's units). `verify.sh` step 15 fails while the option is on or such units remain.

---

## 5. Automation & Verification Runbook

### Scaffolding Command (`scripts/scaffold.sh`)
Scaffolds the pure UI component library, the contact containers, the homepage orchestrator with its page-scoped components and — for catalog sites — the product pages:

```bash
bash skills/bolt-theme-templates/scripts/scaffold.sh [--force] [--products=auto|yes|no]
```

- Existing files are kept; files still carrying `bolt-theme-init`'s `{# bolt-theme-init:placeholder #}` marker (the placeholder homepage) are replaced. `--force` replaces everything.
- `--products=auto` (default) adds `pages/product/`, `containers/products/_featured-products.twig` and the root entrypoints `product.twig` / `product.record.twig` only when `contenttypes.yaml` defines a top-level `products:` ContentType.
- The search page (`pages/search/` and the root entrypoint `search.twig`) is always installed; it warns when `search_results_template` names a file that does not exist.

### Verification Command (`scripts/verify.sh`)
Audits theme architecture compliance:

```bash
bash skills/bolt-theme-templates/scripts/verify.sh
```

**Automated Audits:**
1. **Active theme** detected from `config/bolt/config.yaml`.
2. **Architectural Structure**: `components/`, `containers/`, `pages/`, and `partials/_master.twig` defining `{% block main %}`.
3. **Pure Component Rule**: Greps all `.twig` files in every `components/` folder (root and page-scoped) and **fails if any `setcontent` is detected**.
4. **Page Orchestrator Conventions**: every template in `pages/` (outside `components/`) `{% extends %}` a layout.
5. **Locale Link Safety**: Audits `locale_link(...)` wrapping on template URLs.
6. **Translation trap**: reports `__('key')|default(...)`.
7. **Same interface text everywhere**: fails on a `.photoswipe-gallery` container without `components/ui/lightbox-labels.twig` (PhotoSwipe would show English buttons there); on a multilingual site, warns on an `aria-label` typed in one language instead of coming from the catalog (brand names such as Facebook excepted).
8. **Undefined classes**: colour/token utilities used in templates but missing from the compiled `css/index.css` (e.g. a token name that `bolt-tailwind-theme` does not define). Classes with an arbitrary value (`border-b-(length:--hairline)`, `text-[0.9rem]`) name no token and are not checked.
9. **Canonical classes**: fails when a class has a shorter canonical form (`scripts/canonical-classes.mjs`, see below).
10. **Twig Syntax Linting**: Runs `bin/console lint:twig public/theme/<active_theme>` to catch any syntax bugs.
11. **Search page**: the template Bolt will render exists; no form posts to `path('search')`; no `{{ __(…) }}` printed directly carries the term without `|e`. Then live, against `BOLT_BASE_URL` or — when it is not set — PHP's built-in server started for the check (`scripts/php-server-router.php`, trusted hosts lifted for `127.0.0.1`), `scripts/check-search.php`:
    - `/search` answers 200 with a `searchTerm` form;
    - a real term returns results with HTTP 200: the longest word of a page's `<h1>` (from `sitemap.xml`), searched on that page's own locale (`/<locale>/search` for a page under `/<locale>/`), and the results must link to that page — more often than the page for a term without matches does, so menu links do not count. `BOLT_SEARCH_TERM=word` skips the guess;
    - a term without matches answers 200; markup in the term is not printed as markup (this catches every path, including components that print with `|raw`);
    - every secondary locale from `app_locales`: `/<locale>/search` answers 200, its form submits to `/<locale>/search`, and the results link to `/<locale>/` pages.
    The step fails when no site can be reached: the search page is always verified.
12. **Links that open a new tab** (`scripts/check-new-tab-links.php`): fails when `rel` lacks `noopener` or `noreferrer` on
    - an `<a target="_blank">` in a template;
    - an `<a target="{{ … }}">` whose target Twig prints (a macro such as `getLinkHref()` that returns `_blank` for external URLs);
    - a Twig hash with `target: '_blank'` (attributes passed to a component: `attrs: { target: '_blank', rel: 'noopener noreferrer' }`);
    - an `<a target="_blank">` in `translations/*.xlf` (CDATA or escaped).
    The `tvondracek.cz` credit must have `noopener` without `noreferrer` (section 3). Twig comments are skipped, and a `rel="{{ … }}"` set by Twig is not checked. Links in content written in the admin need nothing: Bolt's HTML cleaner adds `rel="noreferrer noopener"` to every `target="_blank"` link of a rich-text field when it renders it (`sanitise: true` from `bolt-contenttypes`, `_blank` in `htmlcleaner.allowed_frame_targets`), even when the stored HTML has only `rel="noopener"`.
13. **Parameters of printed translations** (`scripts/check-trans-params.php`): fails on a parameter of a `{{ __(…) }}` printed directly that does not end in `|e` (numbers and macro output excepted) — section 4, Escaping.
14. **Record values in attributes** (`scripts/check-attribute-values.php`): fails on a field Bolt prints as HTML inside an attribute, on `|title` / `|excerpt` / `|plaintext` there without a final `|e`, on a field that starts an `href` / `src` without a scheme check, and on a plain-text field printed with `|raw`; warns on `|e` / `|striptags` on an HTML field and on a plain-text field passed to a variable printed with `|raw` — section 4, Escaping: record values in attributes. `bolt-auth/` is skipped.
15. **Catalogs written by hand**: fails while `auto_add_missing_translations` is enabled in `config/packages/translation.yaml`, or while `scripts/clean-xliff.php --dry-run` finds units it added — section 4, Catalogs are written by hand.

Raw HTML in page orchestrators is a judgement call and is not checked automatically; review pages against the rule in section 1.

### Canonical Tailwind Classes (`scripts/canonical-classes.mjs`)
Write every class in its canonical form — the named token utility, not the arbitrary syntax that produces the same CSS:

| Arbitrary | Canonical | Why |
| :--- | :--- | :--- |
| `rounded-[var(--radius-card)]` | `rounded-card` | `--radius-card` is a theme token |
| `max-2xs:text-[0.9375rem]` | `max-2xs:text-meta` | `--text-meta: 0.9375rem` |
| `w-[1.5rem]`, `md:w-[1.5rem]!` | `w-6`, `md:w-6!` | spacing scale |
| `leading-[1.5]`, `aspect-16/9`, `order-none` | `leading-normal`, `aspect-video`, `order-0` | Tailwind's own names |

**Finding them — IDE first, the script always:**
1. **IDE diagnostics**, when the agent is connected to an IDE (PhpStorm / IntelliJ MCP `get_inspections` or `get_file_problems`, VS Code `getDiagnostics`): the Tailwind CSS plugin reports `The class `…` can be written as `…`` as a warning on each template. Use it while editing a file. It does **not** see classes inside Twig expressions or interpolated attributes (`class="… {{ big ? 'col-span-2' : '' }}"`, `class: '…'` include parameters, variant maps), so it misses some.
2. **`canonical-classes.mjs`** — the reusable check, with or without an IDE. It asks the theme's own design system (`tailwindcss canonicalize --css css/tailwind/index.css`, Tailwind CSS v4.3+, the engine behind the IDE hint) about every class token in every template, including Twig strings:
   ```bash
   node vendor/tomvondracek/bolt-skills/skills/bolt-theme-templates/scripts/canonical-classes.mjs        # report, exit 1 when something can be shortened
   node vendor/tomvondracek/bolt-skills/skills/bolt-theme-templates/scripts/canonical-classes.mjs --fix  # rewrite the templates in place
   cd public/theme/<theme> && npm run prod
   ```
   `verify.sh` step 9 runs the report and fails until it is clean.

**Review before `--fix` — a value match is not a meaning match.** The suggestion only says that a token has the same value. A spacing-scale step is already canonical, so the script drops Tailwind's suggestions that replace one with a named token (`size-18` → `size-header` when `--spacing-header: 4.5rem`); it still turns arbitrary values into tokens. When the token has another role, add a semantic token instead and run the check again: a subpage H1 written as `text-[clamp(2.25rem,4vw,3.5rem)]` would become `text-slogan` (the script-font slogan of the same size) — define `--text-page` (with `--text-page--line-height`) and use `text-page`.

**Promote repeated arbitrary values to tokens** (`bolt-tailwind-theme`, section 3): a value used in two or more places with the same meaning becomes a token, and the check then rewrites every use — e.g. `--tracking-label: 0.08em` (uppercase labels), `--spacing-page: clamp(3rem, 6vw, 5.5rem)` (subpage top padding → `pt-page`, `py-page`), `--text-page` / `--text-legal` / `--text-sub` heading sizes. Arbitrary breakpoints are not rewritten by `canonicalize`: after adding `--breakpoint-3xs: 22.5rem`, replace `max-[22.5rem]:` with `max-3xs:` by hand. One-off design measurements (`grid-cols-[repeat(auto-fit,minmax(min(27.5rem,100%),1fr))]`, `flex-[1_1_17.5rem]`, `object-[35%_center]`) stay arbitrary, and so do sizes that only happen to equal a token with another meaning.

Name tokens by role, not by position: `--spacing-page` / `--spacing-page-end` read well as `pt-page`, `py-page`, `pb-page-end`, where `--spacing-page-top` would give the confusing `py-page-top`.

---

## 6. Common Pitfalls & Solutions

| Pitfall | Symptom | Fix |
| :--- | :--- | :--- |
| **`setcontent` in a pure component** | Component breaks or queries DB multiple times when rendered in a loop. | Move the query to a smart container in `containers/` or page orchestrator; pass data to component via props. |
| **Raw HTML in page orchestrators** | Inconsistent markup, duplication between pages, difficult responsive refactoring. | Extract reusable HTML sections into `containers/` and presentational elements into `components/ui/`. |
| **Un-scoped one-off components** | Global `components/` folder gets cluttered with one-time tables or hero banners. | Scope page-specific components in `pages/<page>/components/<comp>.twig`. |
| **Hardcoded URLs without `locale_link()`** | Language switcher breaks or user jumps back to default language. | Always wrap links in `{{ locale_link(item.href) }}` (the button component does it for `href`). |
| **`target="_blank"` without `rel="noopener noreferrer"`** | The opened site can redirect the visitor's original tab through `window.opener`, and it receives the page's URL as `Referer`. | `rel="noopener noreferrer"` on every link that opens a new tab; only the `tvondracek.cz` credit keeps `rel="noopener"` (section 3, `verify.sh` step 12). |
| **Dynamic Tailwind class interpolation** | `bg-{{ color }}-500` classes are purged by Tailwind v4. | Use lookup maps (e.g. `variant_map = { 'primary': 'bg-accent' }`) with full static class strings. |
| **Arbitrary values that a token already covers** (`rounded-[var(--radius-btn)]`, `text-[0.9375rem]`) | Long class strings; the IDE warns "can be written as"; a token change does not reach these places. | `node scripts/canonical-classes.mjs --fix` (section 5), then `npm run prod`. |
| **Colour names outside the token set** (`brand`, `ink-800`, `zinc-*`) | No CSS is generated; components render unstyled. | Use the `bolt-tailwind-theme` tokens; the verification lists missing classes. |
| **Stretched link without `relative`** | The click overlay covers the whole section or page. | `relative` on the card root. |
| **Bolt 3 pager API** (`records.pager`, `pager.totalpages`, `makelink`) | Pagination never renders on Bolt 6. | `{{ pager(records, template = 'components/ui/pagination.twig') }}` (Pagerfanta). |
| **PhotoSwipe attributes on `<img>`** | The lightbox never opens. | `a.photoswipe-gallery__link` inside `.photoswipe-gallery` (`picture.twig` with `pswp: true`). |
| **`__('key')\|default('…')`** | The key is shown instead of the text. | Add the key to every catalog. |
| **A quote in a title breaks the image** | `alt="{{ item.title }}"` ends at the `"`; with `\|e` the page shows `&amp;`. | Make the field plain text (`allow_html: false` + `sanitise: false`, `bolt-contenttypes` rule 7); end Bolt's `\|title` with `\|e` in attributes. |
| **New units appear in `translations/` after browsing or running tests** | `auto_add_missing_translations` is on. | Turn it off and run `scripts/clean-xliff.php` (section 4). |
| **No search template** (`search_results_template: search.twig`, file missing) | `/search` answers 500 or renders the listing template without a form — on every site, linked or not. | `scaffold.sh` (section 3 M); `verify.sh` step 11. |
| **Search form posting to `path('search')`** | On `/en/search`, pressing Search shows the Czech results. | Submit to the current route (`search-form.twig`). |
| **Search term unescaped in `{{ __() }}`** | `<img>` or `<a>` from the URL appears in the heading (Bolt's cleaner keeps allowed tags, `__()` printed directly is not escaped). | `searchTerm\|e` where `__()` is printed directly; the plain term where its result goes to a component that escapes — `\|e` there shows `&lt;b&gt;` and `&amp;amp;`. |
| **„Nalezeno: %count%“** | Only the number is shown: Symfony reads a leading `Word:` as a plural label when `%count%` is passed. | Plural rules: `{1} …\|[2,4] …\|[5,Inf] …`. |
| **Excerpt passed into a component** | `<mark>` shows as text. | `{{ excerpt\|raw }}` in the component: Bolt's `excerpt` filter is HTML-safe only when printed directly. |
| **SEO JSON in excerpts** (`{"title":…}`) | Search results and teasers show the SEO field's JSON (AppoloDev/bolt-seo ≤ 2.2.0 marks it as excerpt text). | `composer update appolodev/bolt-seo` to 2.3 or newer (AppoloDev/bolt-seo#61). A project that must stay on an older version sets `excerpt_format` on ContentTypes with a `seo` field. |
