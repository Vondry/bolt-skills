---
name: bolt-runtime-extensions
description: >-
  Use this skill whenever setting up, modifying, or verifying essential custom PHP
  Twig extensions under src/ in Bolt CMS. Deploys App\LocaleLinkExtension for automatic
  multi-language URL prefixing (locale_link), App\ImageDimensionsExtension for cached
  disk image resolution needed by PhotoSwipe (image_dimensions), and App\FileSizeExtension
  for human-readable download sizes (file_size, format_file_size), and
  App\LocaleGuardSubscriber, which stops unknown ?_locale= values that Bolt accepts
  (HTTP 500 for any visitor) and the session cookie Bolt sets on translated pages, all
  wired through #[Autowire] attributes with no service
  definitions in config/services.yaml.
---

# Bolt CMS Runtime PHP Twig Extensions

While Bolt CMS provides powerful built-in Twig filters, real-world production projects require specialized runtime PHP extensions to handle multi-language URL routing, client-side lightbox animations, and file size formatting.

This skill standardizes the three battle-tested PHP extensions shared across production Bolt CMS repositories, and one event subscriber that guards the locale they rely on.

---

## 1. Overview of Shared Runtime Extensions

```text
src/
├── LocaleLinkExtension.php      # Function: locale_link(path)
├── ImageDimensionsExtension.php # Function: image_dimensions(imageUrl) [Cached]
├── FileSizeExtension.php        # Filters:  file_size(path), format_file_size(bytes)
└── LocaleGuardSubscriber.php    # Request listener: only app_locales reach Bolt
```

| Extension | Twig Interface | Problem Solved |
| :--- | :--- | :--- |
| **`LocaleLinkExtension`** | `locale_link(path)` | **Multi-language link retention.** Automatically prefixes `/en` (or current locale) to internal links when viewing translated pages, while leaving default locale links clean (`/`). Prevents navigation from kicking users back to the default language. |
| **`ImageDimensionsExtension`** | `image_dimensions(imageUrl)` | **PhotoSwipe layout collapse.** PhotoSwipe 5 requires intrinsic `data-pswp-width` and `data-pswp-height` *before* opening slides. Bolt-managed images carry their dimensions in the media library (`image\|media` — read those first); static assets and images without a media entry lack them, so this extension reads disk headers, caches them via Symfony `CacheInterface`, and invalidates on file `mtime`. |
| **`FileSizeExtension`** | `|file_size`, `|format_file_size` | **Human-readable downloads.** Converts disk paths or file attachments into human-friendly strings (e.g. `2.45 MB`, `450 kB`, `0 B`) for PDF brochures, manuals, and catalogs. |
| **`LocaleGuardSubscriber`** | — | **Unvalidated locale.** Bolt takes any `?_locale=` value as the locale: `/search?_locale=/x` answers 500 to anyone, and invented locales fill the cache. |

---

## 2. Extension Implementations & Logic

### A. `src/LocaleLinkExtension.php`
Ensures navigation menus and anchor links work predictably across all languages without forcing developers to hardcode `/en/` or write complex Twig conditions in every template.

→ [`examples/LocaleLinkExtension.php`](examples/LocaleLinkExtension.php)

---

### B. `src/ImageDimensionsExtension.php`
Solves the PhotoSwipe v5 issue where images without Bolt Media database entries collapse to 0×0. It reads `getimagesize()` once from disk and caches the width/height in Symfony Cache, invalidating instantly if the file is replaced. It is the **fallback**: images picked from the media library already have their dimensions in the database (`image|media`).

→ [`examples/ImageDimensionsExtension.php`](examples/ImageDimensionsExtension.php)

---

### C. `src/FileSizeExtension.php`
Provides byte counting and readable formatting for file attachments and downloads. `|file_size` takes the file's public path (`field.path`) and, like `ImageDimensionsExtension`, refuses paths outside `public/`.

→ [`examples/FileSizeExtension.php`](examples/FileSizeExtension.php)

---

### D. `src/LocaleGuardSubscriber.php`
Bolt's `LocaleSubscriber` sets the request's locale from `?_locale=` without checking it, and `/{_locale}/search` is the one frontend route without a `%app_locales%` requirement (bolt/core 6.1.10). Homepage, listing and record pages redirect an unknown locale to the default one; the search page and every static page (`TemplateController`) render with it. Tested on a scaffolded site:

| Request | Without the guard | With it |
| :--- | :--- | :--- |
| `/search?_locale=/x` | **500** — the menu's cache key must not contain `/` | 200, default locale |
| `/search?_locale=zz` | 200, but two more cache entries per invented value (menus; also every `{% cache %}` fragment) | 200, default locale |
| `/qq/search` | 200 | 404 |
| `/<missing page>?_locale=/x` | **500** instead of the 404 page | 404 |
| `/en/search`, `/search?_locale=en` | 200, English, and a `PHPSESSID` cookie | 200, English, no cookie |

→ [`examples/LocaleGuardSubscriber.php`](examples/LocaleGuardSubscriber.php)

**No cookie for a locale nobody reads.** Bolt also stores the locale of the URL in the session and never reads it back, so every visitor of a translated page got a session cookie that is not strictly necessary (§ 89/3 ZEK). The guard removes the value before the response; Symfony sends no cookie for an empty session. The admin's language (`_backend_locale`) and logins are not affected.

**Public responses stay public.** Looking into the session counts as using it, and Symfony then sends `Cache-Control: private`. The guard therefore leaves the session alone when the response is `public` and the URL has no locale (a JSON file, the sitemap): Bolt has stored none there. The version of 1.26.0 looked every time, so each visitor with a session cookie lost the shared cache.

The class belongs on **every** site, single-language ones included. Remove it once a bolt/core release validates the locale itself; `verify.sh` step 2 then has to go with it.

---

## 3. Dependency Injection Configuration (`config/services.yaml`)

Nothing to add. Bolt's stock `config/services.yaml` registers every class in `src/` with autowiring and autoconfiguration (`App\: resource: '../src/*'`), which tags the three extensions for Twig and the subscriber for the event dispatcher. Their scalar arguments come from `#[Autowire]` attributes in the constructors (`%app_locales%`, `%locale%`, `%kernel.project_dir%`), so the classes work in any project without bindings — see [`examples/services_snippet.yaml`](examples/services_snippet.yaml).

Older projects define `App\LocaleLinkExtension` explicitly with `arguments` and a `twig.extension` tag. Once the class has the `#[Autowire]` attributes (an audit or `scaffold.sh --force` copies `examples/LocaleLinkExtension.php` over it), that definition only duplicates them: remove it. `verify.sh` warns while both are present.

**PHP version:** the classes use `mb_trim()`, `mb_ltrim()` and `mb_rtrim()` (native since PHP 8.4; the sites require 8.5) — from PHP 8.4 ECS (`MbStrFunctionsFixer`) asks for them instead of `trim()`, `ltrim()` and `rtrim()`.

---

## 4. Twig Usage Patterns & Recipes

### 1. Multi-Language Navigation Links (`locale_link`)
```twig
{# Automatically renders /sluzby on Czech locale, /en/sluzby on English locale #}
<nav>
    <a href="{{ locale_link('/') }}">Domů</a>
    <a href="{{ locale_link('/sluzby') }}">Služby</a>
    <a href="{{ locale_link('/#kontakt') }}">Kontakt</a>
</nav>
```

### 2. PhotoSwipe Lightbox with Intrinsic Dimensions (`image|media` first, `image_dimensions` as fallback)
```twig
{# PhotoSwipe needs width and height up front to calculate smooth zoom animations.
   Media-library images: dimensions from the database. Others: cached disk probe. #}
{% set media = record.image|media %}
{% set size = media and media.width
    ? { width: media.width, height: media.height }
    : image_dimensions(record.image.path) %}
<div class="photoswipe-gallery">
    <a href="{{ record.image.path }}"
       class="photoswipe-gallery__link"
       data-pswp-width="{{ size.width }}"
       data-pswp-height="{{ size.height }}">
        <img src="{{ record.image|thumbnail(400, 300) }}" alt="{{ record.image.alt|default(record|title|e) }}">
    </a>
</div>

{# Static theme asset (no media entry at all) #}
{% set hero = image_dimensions(asset('img/hero.jpg')) %}
```
`components/ui/picture.twig` from `bolt-theme-templates` implements the same order of preference (`pswp: true`).

### 3. File Downloads with Formatted Size (`field.path|file_size|format_file_size`)
```twig
{% if record.pdf_brochure is defined and record.pdf_brochure is not empty %}
    {% set bytes = record.pdf_brochure.path|file_size %}
    <a href="{{ record.pdf_brochure.path }}" download class="btn btn-secondary">
        <span>Stáhnout katalog (PDF{{ bytes > 0 ? ', ' ~ bytes|format_file_size : '' }})</span>
    </a>
{% endif %}
```
Pass the field's `path` (the public URL such as `/files/2026-01/catalog.pdf`); the field's plain string value is relative to `files/` and would report `0 B`.

---

## 5. Automated Scaffolding & Verification Runbook

### Automatic Installation
To deploy the three extensions and the locale guard in one command (it adds the `app_locales` parameter to `config/services.yaml` when missing, and no service definitions):
```bash
./skills/bolt-runtime-extensions/scripts/scaffold.sh [project-root] [--force]
```
Existing files are kept unless `--force` is given. `LocaleLinkExtension` (the menu, template and cookie-banner examples call `locale_link()`) and `LocaleGuardSubscriber` are needed on every site; remove `ImageDimensionsExtension` / `FileSizeExtension` when the site has no galleries / downloads (the verification then reports a warning, which the site plan lists as expected).

### Verification Script
Run the automated test suite from the project root:
```bash
./skills/bolt-runtime-extensions/scripts/verify.sh
```

The script verifies:
1. `src/LocaleLinkExtension.php` exists, passes PHP syntax check (`php -l`), and provides `locale_link` — and, with `vendor/` installed, behaves safely: `javascript:` / `data:` URLs (also mixed case or with a tab inside the scheme) become `#`, `/page?a=1#x` keeps its query string and hash under the `/en` prefix, and a locale outside `app_locales` never becomes a prefix. An older copy without these checks fails here; replace it with `examples/LocaleLinkExtension.php`.
2. `src/LocaleGuardSubscriber.php` exists and, with `vendor/` installed, drops an unknown `?_locale=`, keeps a known one and answers 404 to an unknown locale in the path, leaves no locale in the session and keeps public responses public (section 2 D).
3. `src/ImageDimensionsExtension.php` exists, provides `image_dimensions`, and integrates with `CacheInterface`.
4. `src/FileSizeExtension.php` exists and provides `file_size` and `format_file_size`.
5. `LocaleLinkExtension` gets `$appLocales` (from its `#[Autowire]` attributes, or in older projects from an explicit definition in `config/services.yaml`) and the `app_locales` parameter exists. Warns when the class has the attributes and `services.yaml` still defines the service.
6. Symfony container compiles (`bin/console lint:container`), all functions/filters appear in `bin/console debug:twig` and the guard listens to `kernel.request`.

---

## 6. Common Pitfalls & Security Safeguards

### Filter name collisions with Bolt core
Bolt core already registers `format_bytes` (`Bolt\Twig\TextExtension`: binary units, `KB`, used in the admin). An extension that registers the same name is silently ignored or replaces core's filter for the admin too — which one wins depends on registration order. Earlier versions of this skill shipped `format_bytes`; `debug:twig --filter=format_bytes` showed core's version, so the skill's never ran. The filter is now `format_file_size`. Before adding any filter or function, check the name is free: `bin/console debug:twig --filter=<name>`.

### Unsafe link schemes
`locale_link()` returns `#` for any scheme other than `http`, `https`, `mailto` and `tel`. Links in buttons, cards and menus often come from editable text fields; without the check, an editor could store `javascript:…` and run it in an administrator's browser.

| Pitfall | Risk / Symptom | Solution |
| :--- | :--- | :--- |
| **Path Traversal in `ImageDimensionsExtension`** | Malicious users input `../../../../etc/passwd`. | `realpath()` check enforces `$imagePath` starts with `$publicDir . DIRECTORY_SEPARATOR`. |
| **Bypassing Symfony Cache** | Calling `getimagesize()` on every request hits disk I/O and degrades TTFB. | Cached for 1 week using `xxh128` hash key combining image path and `filemtime`. |
| **Constructor without `#[Autowire]`** | Container compilation fails with `Cannot autowire service "App\LocaleLinkExtension": argument "$appLocales"` (an older copy of the class and no explicit definition). | Copy `examples/LocaleLinkExtension.php`; its attributes inject `%app_locales%` and `%locale%`. Do not add a `services.yaml` definition next to them. |
| **Fragment jumping across locales** | `locale_link('#kontakt')` prepending `/` forces home reload. | Explicit check for `$path[0] === '#'` leaves local page anchors untouched. |
| **`image_dimensions()` for every image** | A disk read per image although the media library already stored the size. | `{% set media = image\|media %}` first; `image_dimensions(image.path)` only without a media entry. |
| **`record.file\|file_size`** | Always `0 B`: the field value is relative to `files/`. | `record.file.path\|file_size`. |
