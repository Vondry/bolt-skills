---
name: bolt-menu
description: >-
  Use this skill whenever configuring, structuring, or verifying Bolt CMS navigation menus in
  config/bolt/menu.yaml (header 'main', footer columns, submenus, multilingual labels,
  /#anchor formatting, and CTA classes) and rendering them through the Twig Component/Container
  templates (header with dropdowns and mobile drawer, footer columns, nav components, logo).
---

# Bolt CMS Navigation Menus (`bolt-menu`)

This skill defines the architectural rules, configuration standards, and verification runbook for building website navigation in Bolt CMS using `config/bolt/menu.yaml` and consuming it in Twig templates.

---

## Architectural Principles

In Bolt CMS, menus represent the **Information Architecture (IA)** and interface shell of the website. Unlike dynamic editorial content stored in the database, menus live in `config/bolt/menu.yaml` so that navigation remains deterministic, version-controlled in Git, and decoupled from content lifecycles.

```mermaid
flowchart TD
    Config["config/bolt/menu.yaml<br/>(main, footer, submenus)"] --> Builder["Bolt FrontendMenuBuilder<br/>(resolves locale label & URIs)"]
    Builder --> TwigFunc["Twig: menu_array('main')<br/>menu_array('footer')"]
    TwigFunc --> ContainerHeader["Smart Container<br/>containers/header/_menu.twig<br/>- splits CTAs<br/>- hides the homepage link on the homepage"]
    TwigFunc --> ContainerFooter["Smart Container<br/>containers/footer/_footer.twig<br/>- columns, contacts, socials & legal links"]
    ContainerHeader --> CompNavItem["Pure Component<br/>components/nav/item.twig<br/>locale_link(item.uri)"]
    ContainerHeader --> CompDropdown["Pure Component<br/>components/nav/dropdown.twig<br/>accessible accordion"]
    ContainerHeader --> MobileDrawer["Mobile Drawer<br/>[data-mobile-menu=drawer]"]
    ContainerHeader --> Logo["Pure Component<br/>components/brand/logo.twig"]
    CompDropdown --> MenuTs["js/src/menu.ts (bolt-theme-init)<br/>accordions + drawer"]
    MobileDrawer --> MenuTs
```

### Core Menus Defined in `config/bolt/menu.yaml`
1. **`main`**: The primary top navigation for the header. Contains top-level links, dropdown submenus, and optional Call-to-Action (CTA) items.
2. **`footer`**: Multi-column footer links organized as category headings with child `submenu:` lists.

---

## Critical Rules for `config/bolt/menu.yaml`

### 1. Mandatory Root Slash on Anchors (`/#section`)
> [!IMPORTANT]
> **Never write bare anchor links like `#kontakt` or `#sluzby` in `menu.yaml`.**
> Anchor links **must always** start with a leading slash: `/#kontakt`, `/#o-nas`.

**Why?**
- On the **homepage** (`/`), the browser recognizes the same URL base and smoothly scrolls to `<section id="kontakt">` without reloading.
- On a **subpage or record detail page** (e.g. `/zasady-ochrany-osobnich-udaju`, `/blog/novinka`), a bare `#kontakt` link would attempt to find an anchor on the current subpage, failing completely. A link written as `/#kontakt` cleanly navigates back to the homepage and jumps to `#kontakt`.

### 2. Multilingual Label Parity
When a website supports multiple languages (the codes in `app_locales` in `config/services.yaml`), labels in `menu.yaml` must be declared as a per-locale map containing every code:

```yaml
# Good: Localised dictionary matching configured locales
- label: { cs: 'O nás', en: 'About us', de: 'Über uns' }
  link: /o-nas
```

Bolt's `FrontendMenuBuilder` automatically checks the current request locale (`$twig->getHtmlLang()`), resolves the matching key (falling back to the default locale, then to `title`), and returns the translated string in `item.label`.

### 3. Clean Internal Links Without Locale Prefixes
> [!WARNING]
> **Never hardcode language prefixes in links (`/cs/...` or `/en/...`).**
> Always write the canonical clean path (`/o-nas`, `/kontakt`, `/#sluzby`).

In Twig templates, wrap all URLs in `locale_link(item.uri)` (provided by `bolt-runtime-extensions`). The runtime extension dynamically prepends `/<locale>` when not on the default language while leaving the default language clean.

### 4. Classification & Modifier Flags (`class: cta`, `class: has-submenu`)
Use the `class` attribute in `menu.yaml` as semantic behavioral hooks:
- `class: cta`: Marks an item as a primary Call-to-Action button (e.g. "Rezervovat", "Kontakt").
- `class: has-submenu`: Marks an item having nested dropdown children.

In header Twig templates, split the array using Twig filters:
```twig
{% set nav_items  = menu_array('main') %}
{% set cta_items  = nav_items|filter(i => i.class is defined and 'cta' in i.class|split(' ')) %}
{% set link_items = nav_items|filter(i => i.class is not defined or 'cta' not in i.class|split(' ')) %}
```

Classes written in `menu.yaml` are picked up by Tailwind because `css/tailwind/index.css` scans `config/bolt/menu.yaml` (`@source`).

---

## Configuration Recipes

### Recipe A: Anchor-Based Single Page Landing (`menu_landing.yaml`)
Best for single-page service, professional-practice or personal websites, where every section of the homepage is an anchor:

→ [`examples/menu_landing.yaml`](examples/menu_landing.yaml)

### Recipe B: Hierarchical Multi-Page Catalog (`menu_catalog.yaml`)
Best for corporate, manufacturing, or e-commerce catalog sites with product groups in a dropdown:

→ [`examples/menu_catalog.yaml`](examples/menu_catalog.yaml)

### Recipe C: Conditional Event / Media Site (`menu_conditional.yaml`)
Best for event, conference or media websites whose homepage sections (programme, performers, tickets) only make sense while their ContentType has published entries. Guard such items in the header template, e.g. `{% setcontent performers = 'performers' limit 1 %}` in the container (inside `{% if config.get('contenttypes/performers') %}`) and skip the `/#ucinkujici` item when `performers` is empty:

→ [`examples/menu_conditional.yaml`](examples/menu_conditional.yaml)

The recipes (also written by `scaffold.sh --profile=…`) are starting points: replace their items with the site's own information architecture.

---

## Twig Integration: Component & Container Architecture

Follow the standard theme architecture from `bolt-theme-init` (Integration Contract in `WORKFLOWS.md`). The master layout `partials/_master.twig` includes `containers/header/_menu.twig` in `{% block header %}` and `containers/footer/_footer.twig` in `{% block footer %}`.

### JavaScript Hooks (`js/src/menu.ts` from `bolt-theme-init`)

| Hook | Element | Behaviour |
| :--- | :--- | :--- |
| `[data-sticky-header]` | `<header id="site-header">` | Height subtracted from anchor scroll targets (`auto-scroll.ts`) |
| `[data-dropdown-toggle="<id>"]` → `#<id>.dropdown` | Submenu button and panel (`components/nav/dropdown.twig`) | Accordion: click / ArrowDown opens, Escape / a press outside closes, `aria-expanded` and `inert` kept in sync, height animated via `.dropdown` |
| `[data-menu-toggle]` | `#menu-toggle` button; `data-label-open` / `data-label-close` hold the translated `aria-label`s | Opens the drawer |
| `[data-mobile-menu="drawer"]` | `<aside id="mobile-drawer" role="dialog" aria-modal="true">` (starts `inert`, `aria-hidden="true"`, `translate-x-full`) — a modal dialog for screen readers, matching the focus trap | Slide-in drawer with focus trap and body scroll lock |
| `[data-menu-backdrop]` | `#menu-backdrop` | Shown with the drawer; a click closes it |
| `[data-menu-close]` | `#menu-close` and the drawer links | Close the drawer (links also close it automatically) |
| `[data-cookie-settings]` | Footer "Nastavení cookies" button | Opens the consent settings, second layer of the banner (`bolt-cookie-consent`) |

For a height-animated panel below the header bar instead of a drawer, use `data-mobile-menu="collapse"` on the panel (see `bolt-theme-init`, section 3D).

### Translation Keys
The containers use these keys; `examples/translations.cs.xlf` and `examples/translations.en.xlf` hold their Czech and English texts. Merge them into every catalog:
```bash
php vendor/tomvondracek/bolt-skills/scripts/merge-xliff.php \
    vendor/tomvondracek/bolt-skills/skills/bolt-menu/examples/translations.cs.xlf translations/messages.cs.xlf
```
`nav.main_label`, `nav.open_menu`, `nav.close_menu`, `nav.mobile_label`, `nav.menu`, `footer.socials`, `footer.rights`, `footer.privacy`, `footer.cookie_settings`, `footer.credit`.

### 1. Smart Container: `containers/header/_menu.twig`
The smart container retrieves data using `menu_array('main')`, applies business rules (CTA split, homepage-link guard by route `homepage` / `homepage_locale`, active state compared through `locale_link()` so it also works on `/en/…` pages), and renders the header with the desktop navigation and the mobile drawer:

→ [`examples/templates/containers/header/_menu.twig`](examples/templates/containers/header/_menu.twig)

### 2. Pure Component: `components/nav/item.twig`
Pure presentational component with zero database calls:

→ [`examples/templates/components/nav/item.twig`](examples/templates/components/nav/item.twig)

### 3. Pure Component: `components/nav/dropdown.twig`
Accessible dropdown driven by the accordion in `menu.ts`:

→ [`examples/templates/components/nav/dropdown.twig`](examples/templates/components/nav/dropdown.twig)

### 4. Smart Container: `containers/footer/_footer.twig`
Footer columns from `menu_array('footer')`, brand column with logo, bio, phone and e-mail, social links and the legal bottom bar. Uses the dark `night` palette of `bolt-tailwind-theme`.

The bottom bar ends with the author credit („Vytvořil Tomáš Vondráček“, `footer.credit`). The portfolio it links exists in Czech and English only, so the link follows the page's language instead of the site's locale list:

| Page language | Link |
| :--- | :--- |
| `cs` (also the only language of a Czech-only site) | `https://tvondracek.cz` |
| any other (`en`, `de`, `sk`, …) | `https://tvondracek.cz/en` |

Keep the link absolute and outside `locale_link()`: that function prefixes the site's own paths, and would send a German page to `/de`, which the portfolio does not have.

The credit opens in a new tab with `rel="noopener"` and **without** `noreferrer`, so the portfolio sees which site a visitor came from. It is the only exception: every other `target="_blank"` link carries `rel="noopener noreferrer"` (the social links here, and `bolt-theme-templates` section 3, whose `verify.sh` step 12 checks both).

→ [`examples/templates/containers/footer/_footer.twig`](examples/templates/containers/footer/_footer.twig)

### 5. Pure Component: `components/brand/logo.twig`
Logo image from `theme.yaml` (`logo.default`, `logo.light` for dark backgrounds), or the site name as text when no logo is configured:

→ [`examples/templates/components/brand/logo.twig`](examples/templates/components/brand/logo.twig)

---

## Automation Scripts

### Scaffolding Script (`scripts/scaffold.sh`)
Scaffolds `config/bolt/menu.yaml` based on project archetypes:

```bash
# Auto-detect profile from ContentTypes:
bash skills/bolt-menu/scripts/scaffold.sh

# Force specific profile:
bash skills/bolt-menu/scripts/scaffold.sh --profile=landing --force
bash skills/bolt-menu/scripts/scaffold.sh --profile=catalog --force
bash skills/bolt-menu/scripts/scaffold.sh --profile=conditional --force

# Also copy Twig container and component templates into the active theme
# (header, footer, nav item, nav dropdown, brand logo; existing files are kept):
bash skills/bolt-menu/scripts/scaffold.sh --profile=catalog --templates --force
```

> [!NOTE]
> `bolt/project` ships a sample `config/bolt/menu.yaml`. Without `--force` the script stops at "already exists" **before** copying the templates, so pass `--force` on a new project (the written menu is a placeholder to be replaced with the site's IA).

### Verification Script (`scripts/verify.sh`)
Runs automated validation against Bolt CMS menu requirements:

```bash
bash skills/bolt-menu/scripts/verify.sh
```

**Checks Performed:**
1. Verifies `config/bolt/menu.yaml` exists.
2. Validates YAML syntax via `bin/console lint:yaml` and `Symfony\Component\Yaml\Yaml::parseFile`.
3. Validates mandatory `main:` menu and nested schema.
4. Checks multilingual parity: warns if a locale from `app_locales` in `config/services.yaml` is missing in a `label:` map (falls back to `locales:` in `config/bolt/config.yaml` on older projects).
5. Checks anchor formatting: errors on bare `#section` and enforces `/#section`.
6. Checks clean paths: warns if a link starts with a hardcoded prefix of one of the configured locales (`/cs/`, `/en/`, …).
7. Theme integration check: verifies `menu_array('main')` is called in the active theme, warns when `js/src/menu.ts` has no Escape handling (an opened mobile menu or dropdown cannot be closed from the keyboard), and warns on a site with another language than `cs` when the author credit links the portfolio without following the page's language.
8. Verifies all menu URLs are wrapped in `locale_link(...)`.

---

## Common Pitfalls & Solutions

| Pitfall | Symptoms | Fix |
| :--- | :--- | :--- |
| **Bare `#anchor` in `menu.yaml`** | Anchor links fail when user visits from subpages (e.g. privacy policy). | Always use leading slash: `/#kontakt` instead of `#kontakt`. |
| **Hardcoded `/en/` or `/cs/` in `link`** | Language switcher produces double prefixes (e.g. `/en/en/contact`) or breaks on default locale. | Write clean canonical paths (`/contact`). Twig's `locale_link(item.uri)` handles the prefix. |
| **Missing translation in `label` dict** | Menu item falls back to title or renders empty string in secondary locale. | Ensure every configured locale has a key: `{ cs: '...', en: '...' }`. |
| **Homepage link (`/`) shown on homepage** | Redundant "Úvod" link clutters the navbar next to the logo. | Detect the homepage by route (`app.request.attributes.get('_route') in ['homepage', 'homepage_locale']`) and filter: `nav_items\|filter(i => not (on_homepage and i.link == '/'))`. |
| **Active state compared with the unprefixed URI** | Items are never highlighted on `/en/…` pages. | Compare `locale_link(item.uri)` with `app.request.pathinfo`. |
| **`hidden group-hover:block` / `focus-within:block` on the dropdown panel** | Keyboard users cannot open the submenu (a hidden panel cannot receive focus) and `aria-expanded` never changes. | `.dropdown` panel + `data-dropdown-toggle` button driven by `menu.ts`. |
| **Drawer markup without the `data-*` hooks** | The mobile menu button does nothing. | `data-menu-toggle`, `data-mobile-menu="drawer"`, `data-menu-backdrop`, `data-menu-close` as in the header container. |
| **Colour names outside the token set** (`brand`, `ink-800`) | Undefined names generate no CSS; the header renders unstyled. | Use the tokens of `bolt-tailwind-theme` (`ink`, `ink-2`, `accent`, `surface`, `stroke`, `night*`). |
| **Using deprecated `{{ menu() }}`** | Unstyled default HTML markup from Bolt core overrides custom Tailwind classes. | Always use `menu_array('main')` and iterate using your own components. |
