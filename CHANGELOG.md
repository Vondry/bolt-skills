# Changelog

All notable changes to `tomvondracek/bolt-skills`. Versions follow [Semantic Versioning](https://semver.org/).

## 1.26.1 — 2026-12-27

Fixes from checking the skills on eight live projects: 1.26.0's `LocaleGuardSubscriber` made public responses private for visitors with a session cookie, and several checks reported problems that were none. Replace `src/LocaleGuardSubscriber.php`; the steps are under "Migrating a project".

### Fixed
- `bolt-runtime-extensions`: `LocaleGuardSubscriber` made public responses private. It looked into the session on every page; Symfony counts that as using it and answers `Cache-Control: private`, so a visitor with a session cookie got no shared caching of a JSON file or the sitemap. It leaves the session alone now when the response is `public` and the URL has no locale. `verify.sh` step 2 fails on the version of 1.26.0.
- `bolt-asset-caching`: `ThumbnailGuardSubscriber` lowers a side above 3000 px without a word, also when a template asks for it — tall gallery images (`height=6400, fit='max'`) came out smaller after the migration to 1.26.0. `verify.sh` step 5 compares the sizes in the templates with the guard's `$maxSize` and warns; SKILL.md shows how to raise it.
- `bolt-tailwind-theme`: the focus ring check assumed the accent colour, so it warned about themes whose dark zones set a ring of their own through a utility, a plain colour or another custom property. It reads the theme's `:focus-visible` rule and every value its property gets. `tests/contrast.php` covers it.
- `bolt-add-language`: a text of Bolt itself that a project translated for its own language (`label.about`, which Bolt lacks in Czech) was reported missing in English, although Bolt ships it there. Bolt's own catalog of the checked language counts now.
- `bolt-map`: `verify.sh` failed on a theme that keeps the style URL in `theme.yaml` instead of `js/map.js`.
- `bolt-audit`: the summary could show `FAIL` with 0 problem lines, because it subtracted a verdict line it had never counted and did not count lines marked only with `❌`; `⚠` lines count as warnings now.
- `bolt-code-quality`: `phpstan.dist.neon` sets `tmpDir: var/cache/phpstan`. By default all projects of a machine share one result cache, and two analyses at the same time stopped with an internal error (Pitfall 6).
- `bolt-extension-setup`: the comment of `tomvondracek-requestanalytics.yaml` called an unknown key an error; the extension only reports it.

### Migrating a project
- Copy `skills/bolt-runtime-extensions/examples/LocaleGuardSubscriber.php` over `src/LocaleGuardSubscriber.php`, then `php bin/console cache:clear`.
- Run `bolt-asset-caching`'s `verify.sh`; when step 5 warns, set `$maxSize` of `App\ThumbnailGuardSubscriber` in `config/services.yaml` to the size it names.
- Add `tmpDir: var/cache/phpstan` to `phpstan.dist.neon`.

## 1.26.0 — 2026-12-27

Fixes from an audit of every skill: an upload sandbox that cannot be switched off from the URL, verifiers that fail when their checker dies, and a ready withdrawal form for shops, mandatory in Czechia from 1 January 2027. Update `public/.htaccess` on live sites first; the steps are under "Migrating a project".

### Security
- `bolt-htaccess`: the upload sandbox could be switched off from the URL. `/files/x.svg?a=.pdf` and `/%74humbs/…/x.svg` were served without the `sandbox` policy, because the condition read `%{THE_REQUEST}`, whose query string and percent-encoding belong to the visitor — an SVG with scripts in `files/` ran on the site's origin. The policy now tests the file on disk, and a `BOLT_THUMB` rewrite mark covers thumbnails Bolt renders through PHP. `verify.sh` fails on the old condition and requests both URLs live (Pitfall 12).
- `bolt-testing`: the smoke test no longer opens a database it cannot copy. Only SQLite files in `var/data` were replaced by copies, so a MySQL or PostgreSQL URL in `.env` — the production one, by `bolt-security-hardening` Step 1 — was handed to the local server, and the test ran on the live database. The local server now refuses to start and the tests are skipped with the reason (never the URL); such a site is tested with `SMOKE_BASE_URL`.
- `bolt-runtime-extensions`: any visitor could trigger a 500 with `/search?_locale=/x`. Bolt core takes every `?_locale=` value as the locale and `/{_locale}/search` accepts any locale; the value ends in cache keys, so each invented one also left its own copies in the cache. New `src/LocaleGuardSubscriber.php` (scaffolded, verified in step 2) drops an unknown `?_locale=` and answers 404 to an unknown locale in the path. `locale_link()` no longer uses a locale outside `app_locales` as a prefix: on a page without a menu, `?_locale=/example.com` turned its links into `//example.com/…`.
- `bolt-asset-caching`: anybody could fill the disk by requesting `/thumbs/<any size>/…`, because Bolt keeps every size it renders. New `examples/ThumbnailGuardSubscriber.php` keeps the newest 40 variants of an image and caps a side at 3000 px (`/thumbs/9000x9000/`: 1.8 s → 0.24 s); no request is refused. `verify.sh` step 5 warns when it is missing.
- `bolt-security-hardening`: the optional admin restriction by IP address did nothing on a host that serves the domain from a subfolder (`/domains/<domain>/public/`): the `<If>` never matched and `/bolt` stayed open without an error. Step 9 now uses a rewrite rule that works on every layout; `verify.sh` warns about the old form. The Nginx example sent thumbnails without the upload sandbox, so an SVG thumbnail ran its scripts; they have their own `location @thumbnail` now.
- `bolt-htaccess`: archives (`backup.zip`, `dump.sql.gz`), hidden files (`.htpasswd`, `.git-credentials`), keys and editor leftovers (`dump.sql~`) in `public/` were downloadable. They answer 403 now, whatever their case; `.zip` and `.tgz` uploads in `files/` and `/.well-known/` keep working.

### Added
- `bolt-tailwind-theme`: `scripts/check-contrast.php` computes the WCAG contrast of the colour tokens (hex, `rgb()`, `oklch()`); `verify.sh` step 6 fails on text below 4.5:1 and warns about focus rings, field borders and the accent as text.
- `bolt-legal-cz`: the withdrawal form „Odstoupit od smlouvy“ (§ 1830a OZ, mandatory from 1 January 2027). `scaffold.sh --consumers --online-contracts` installs a controller, a page, settings and Czech / English texts: the statement goes to the operator, its text with the date and time of sending to the consumer. No cookie and no database; when the mail cannot be sent the page says so instead of confirming. `verify.sh` has a step for it. A project with a form of its own keeps it.
- CI scaffolds every skill on a stock `bolt/project`, checks that the site boots and the verifiers pass, and that each verifier fails when its checker dies (`tests/stock-project.sh`). `tests/skill-docs.sh` checks the length and the links of every `SKILL.md`.

### Changed
- Shorter `SKILL.md` files: code that repeated a file of `examples/` is replaced by a link to it (`bolt-theme-templates`, `bolt-menu`, `bolt-runtime-extensions`, `bolt-code-quality`, `bolt-tailwind-theme`, `bolt-theme-init`, `bolt-extension-setup`, `bolt-helper-pages`, `bolt-contenttypes` — about 2,900 lines). The copies had drifted: the documented stock badge printed its count without `|e`, the product breadcrumb had a fixed `/produkty`. Every `SKILL.md` is now at most 500 lines.
- `bolt-asset-caching`: `thumbnails.save_files` is `false` on bolt/core 6.0.1 – 6.1.x. The skill required `true`, but these versions save to a path no URL points to, so it only wrote a second copy of every thumbnail. `verify.sh` reads the installed version and says which value it needs, and its delivery check reports thumbnails served by PHP as the known upstream limit (`--thumbnails-by-php`) instead of failing on every supported version. The example `security.yaml` has the login throttling of `bolt-security-hardening`.
- `bolt-runtime-extensions`, `bolt-cookie-consent`: translated pages set no session cookie any more. Bolt stores the locale of the URL in the session and never reads it, so every visitor of `/en/…` got `PHPSESSID`; the consent skill listed it as strictly necessary, against its own rule INV-02. `LocaleGuardSubscriber` removes the value, `privacy-config.php` no longer adds the item, and `verify.sh` step 10 asks for the guard instead of an inventory entry.
- `bolt-code-quality`, `bolt-testing`: `tests/` is analysed too. The composer script passed `src` to PHPStan, so the documented coverage of the tests never happened. The paths live only in `phpstan.dist.neon` and `ecs.php`; `bolt-testing`'s scaffold adds `tests`, both `verify.sh` warn about a script with its own paths.

### Fixed
- `bolt-auth-screens`: on a project without `symfony/lock` — a stock `bolt/project` has none — the scaffold wrote rate limiters that stop the container from compiling, so every page and `bin/console` failed. The full workflow hid it, because the request analytics extension installs the package. `scaffold.sh` now checks for `symfony/rate-limiter` and `symfony/lock` first and changes nothing until they are installed; `verify.sh` names the missing package.
- `bolt-legal-cz`: the check of the „Odstoupit od smlouvy“ control (mandatory from 1. 1. 2027) passed when the link led to a 404, because the footer partial prints the link for any `withdrawal_url`. `check-site.php` now follows the control and fails when its page does not answer 200 or holds no withdrawal form (a newsletter form does not count) and when it only opens an e-mail; a missing „Potvrdit odstoupení od smlouvy“ button is a warning.
- `verify.sh` of `bolt-security-hardening`, `bolt-performance`, `bolt-edit-links`, `bolt-readme`, `bolt-contenttypes`, `bolt-add-language`, `bolt-cookie-consent`, `bolt-legal-cz`, `bolt-testing`, `bolt-auth-screens` and `bolt-theme-templates` (steps 14 and 15): a checker that died (out of memory, a fatal error) printed no `FAIL` line, so the run was reported as passed although nothing had been checked — `bolt-security-hardening` even said "No open security defect found". An exit status above 1 is now a failure that names the checker.
- `bolt-asset-caching`: `check-delivery.php` reported "every thumbnail and upload is served from disk" for a site that was down or answered 5xx, because no page meant no image and no problem. It fails when no page answers 200 and warns when the pages reference no thumbnail or upload.
- `bolt-contenttypes`: every complete example broke a rule of the skill itself — the "production-ready" template had no `slug:` (rule 9: Bolt would name `homepage` "domovska-stranka"), and the set example used the reserved `label` (rule 8). The template is now `examples/contenttypes.yaml` and passes `verify.sh`; `tests/contenttype-examples.php` runs every ContentType example of every skill through the validator. `verify.sh` counts its five sections correctly.
- `bolt-tailwind-theme`, `bolt-theme-init`: the keyboard focus ring was 2.66:1 on the dark footer (WCAG 1.4.11 needs 3:1). The zone an element sits in now sets the ring colour (`--focus-ring`): accent on light surfaces, `night-ink` on the night palette. `examples/index.css` of `bolt-tailwind-theme` imports the PhotoSwipe stylesheet, as its text says: a theme that took the file had an unstyled lightbox.
- `bolt-htaccess`: `verify.sh` failed on the layout the skill recommends, a document root on `public/` without a root `.htaccess`. It passes when `public/.htaccess` carries the HTTPS redirect.
- `bolt-disable-api`: `verify.sh` never looked at the permissions of Step 3, so Bolt's stock `api:get: [ PUBLIC_ACCESS ]` passed although only the firewall rule kept the records private. Step 3 of the script fails on an `api:*` permission open to visitors or plain users and warns while the admin menu shows the API.
- `bolt-cookie-consent`: the focus ring of Accept and Reject was 2.66:1 on the dark banner; the buttons take the ring of their zone (`bolt-tailwind-theme` 5 I).
- `bolt-audit`: with live checks off, the search and sign-in checks still started the project on PHP's built-in server — on the database its `.env` names — and sent requests, among them POSTs. Nothing is started without `--base-url` now; `--local-server` turns the two checks on. `audit.sh` stopped without a message in a repository that has no commit yet, the state its own instructions for taken-over projects recommend.
- `bolt-auth-screens`: the header check failed on every site in dev mode, because Symfony's debug toolbar adds `'unsafe-inline'` to the policy; it is accepted from a debug kernel only. `verify.sh` no longer stops silently when `translations/` is empty.
- `bolt-theme-templates`: the product page passed the sets of `record.specs` to the specification table, where `item.value` is Bolt's `getValue()` (an array), not the sub-field; it maps `spec_label` / `spec_value` now. The search field had no visible focus ring (`outline-none` switched it off) and a 1.23:1 border. The search check no longer takes the profiler's pages for pages of the site.
- `bolt-map`: when the map cannot be drawn (no WebGL, tile server down, blocked script) or the page is printed, visitors saw an empty box. The address (`contact.address`, or the `address` parameter) is behind the map now.
- `bolt-theme-templates`: the check of values in attributes took every value named like a ContentType field for a record field, so `contact.email` from `theme.yaml` failed on a site with an `email` field, among them the shipped privacy page. It follows a variable to `config.get(…)` or to a literal list first.

### Migrating a project
- `public/.htaccess`: replace the sandbox `<If>` with the two `Header` lines and the `RewriteRule ^thumbs/ - [E=BOLT_THUMB:1]` rule of `skills/bolt-htaccess/examples/public.htaccess`, upload the file, then `BOLT_BASE_URL=https://… bash vendor/tomvondracek/bolt-skills/skills/bolt-htaccess/scripts/verify.sh`.
- `bash vendor/tomvondracek/bolt-skills/skills/bolt-testing/scripts/scaffold.sh --update` — before the next `make smoke` on a site with a MySQL or PostgreSQL database.
- `bash vendor/tomvondracek/bolt-skills/skills/bolt-runtime-extensions/scripts/scaffold.sh` adds `src/LocaleGuardSubscriber.php`; copy `examples/LocaleLinkExtension.php` over `src/LocaleLinkExtension.php` (or `--force` when none of the extensions was changed), `php bin/console cache:clear`, then check that `/search?_locale=/x` answers 200.
- Focus ring: replace the `:focus-visible` rule of `css/tailwind/index.css` with the three rules of `skills/bolt-tailwind-theme/examples/index.css`, remove `focus-visible:outline-accent` / `-ink` / `-night*` from the templates (`button.twig`, `search-form.twig`, `_cookie-banner.twig`), `npm run prod`, bump `assets_version`.
- Thumbnails: copy `skills/bolt-asset-caching/examples/ThumbnailGuardSubscriber.php` to `src/`, set `thumbnails.save_files: false` in `config/bolt/config.yaml` (bolt/core 6.1.x), delete `public/thumbs/*_files/` locally and on the server.
- A site that restricts `/bolt` by IP address: replace the `<If>` with the rule of `bolt-security-hardening` Step 9 and check from another network that `/bolt/login` answers 403. Nginx: take the `/thumbs/` and `@thumbnail` locations of `examples/docker/nginx_security.conf`.
- Session cookie: with `LocaleGuardSubscriber` in place, delete the `PHPSESSID` item with the purpose „…pamatuje zvolený jazyk“ from `privacy.cookies` (keep it when a form with CSRF protection needs the session, with that purpose only) and add a changelog entry; no new consent is needed.
- Static analysis: remove `src` from the end of the composer script `phpstan`, take `examples/ecs.php`, run `bolt-testing`'s `scaffold.sh` (adds `tests` to `phpstan.dist.neon`), then `make cscheck`.
- **Sites that sell to consumers online, before 1 January 2027:** run `bolt-legal-cz`'s `scaffold.sh` with the same options as before, merge `examples/withdrawal/translations.<locale>.xlf`, set `legal.withdrawal_url: '/odstoupeni-od-smlouvy'` when it is empty, check that `MAILER_DSN` in `.env` sends, clear the cache, and send one withdrawal through the form.

## 1.25.0 — 2026-12-07

A clickable logo on the sign-in screens and a login form that tabs straight from the password to the button.

### Changed
- `bolt-auth-screens`: the logo badge on the brand panel links to the homepage, like the domain link under the site name (mouse and touch only: `tabindex="-1"` and `aria-hidden`, since the domain link already gives keyboard and screen-reader users the same destination). „Zapomenuté heslo“ moved from the password's label row to under the form, after the sign-in button (in `ba-foot`, as „Zpět k přihlášení“ on the reset screens), so tabbing through the login no longer stops at it between the username and the password; without a mailer the `bolt_auth.reset_unavailable` hint takes its place there. `ba.password()` loses its `link` argument (`ba.password(field, label, invalid, autocomplete)`). `preview.php check` (verify.sh section 8) fails when the reset link comes before the button or the badge has no link.

### Migrating a project
- `bash vendor/tomvondracek/bolt-skills/skills/bolt-auth-screens/scripts/scaffold.sh --update`, then `php bin/console cache:clear`. A project that calls `ba.password()` in its own templates drops the fourth (`link`) argument.

## 1.24.0 — 2026-12-07

A README that describes the project instead of Bolt's skeleton.

### Added
- `bolt-readme` (new skill): when a site is done (WORKFLOWS 8.5, the last step before the Definition of Done), `README.md` is rewritten from Bolt's stock "Bolt 5 standard project skeleton" into the project's own: what the site is and for whom, live and admin URLs, operator, stack and versions, content model (every ContentType), pages and redirects, custom code, local setup (incl. how to get a database), theme build, tests, deployment, operations (where secrets and live data are, cron, accounts) and further reading. `scripts/facts.php` reads the facts out of the project — `composer.lock`, `.env` hosts (never secret values), `contenttypes.yaml` with record counts, `menu.yaml`, the routes and `app:*` commands the project adds, `src/`, the theme, `make` targets, CI jobs, tests, hosting hints, `AGENTS.md` and `docs/`; `examples/README.template.md` gives the sections. `verify.sh` fails on stock text or placeholders, missing sections, drift (theme, ContentTypes, `make` targets, links; Bolt version and domain warn) and on the value of any secret from `.env` / `.env.local` or credentials in a URL. In `verify-all.sh`, `bolt-audit` and `bolt-build` Step 6.

- `bolt-testing`: `testHomepageLinksWork` opens every link of the homepage to the site itself (menus, footer, buttons) — a menu item pointing at a removed page fails.

### Changed
- `WORKFLOWS.md` Phase 8: 8.5 is the project README, 8.6 the Definition of Done (which now asks for it).

### Fixed
- `bolt-testing`: the asset check ignores third-party hosts (analytics scripts, SDKs) instead of requesting their paths from the site; URLs with non-ASCII characters (`×` in Bolt's thumbnail URLs) are percent-encoded before `parse_url()`, which replaced bytes of them and sent a wrong path.

### Migrating a project
- `bash vendor/tomvondracek/bolt-skills/skills/bolt-testing/scripts/scaffold.sh --update` (the smoke test's new link check and fixes).
- `php vendor/tomvondracek/bolt-skills/skills/bolt-readme/scripts/facts.php`, write `README.md` from `skills/bolt-readme/examples/README.template.md`, then `bash vendor/tomvondracek/bolt-skills/skills/bolt-readme/scripts/verify.sh`.

## 1.23.0 — 2026-12-07

A testing skill with a production smoke test, catalogs that only change by hand, record values escaped by Twig itself in attributes, and an `AGENTS.md` that records decisions instead of a change log.

### Added
- `bolt-testing` (new skill): the PHPUnit setup every project already carries (strict `failOn*`, unit / integration suites, `.env.test` for a production `.env`, `KernelTest`, `ServiceWiringTest`) and a **production smoke test**: `ProductionServer` runs the site with `APP_ENV=prod`, debug off, every `.env` value as a real variable (so `.env.local` cannot win), a fresh production cache and copies of the `var/data` SQLite databases — or uses `SMOKE_BASE_URL` for a running site — and `ProductionSmokeTest` opens every page of `tests/Smoke/smoke-pages.yaml` (status, `<title>`, `<h1>`, `contains`, redirects) and of the sitemap (200, title, `<html lang>`, no error / debug output / `[DOPLNIT]`) and checks the homepage's built assets. `make smoke` before an upload, `SMOKE_BASE_URL=https://… make smoke` after it; a manual CI job for the live site. `scripts/suggest-pages.php` starts the page list from the current site; `scaffold.sh`, `verify.sh` (runs the smoke test; `--no-run`), `references/functional-tests.md` (running Bolt requests in the test kernel). In `WORKFLOWS.md` 1.4, 7.4, 7.5, 8.1, 8.3, 8.5 and Appendix A, `verify-all.sh` and `bolt-audit` (static checks only — the smoke run records bot hits in the analytics database).
- `scripts/clean-xliff.php`: removes the units php-translation's `auto_add_missing_translations` wrote into `translations/` — a target equal to its source, or the source with its placeholders filled in (`… %s characters` → `… 255 characters`); keeps (and lists) an identical unit when another catalog translates the key differently (fallback locale). `--dry-run` lists and exits 1 when something would be removed.

### Fixed
- `bolt-theme-templates` section 4 "Catalogs are written by hand": Bolt's stock `translation.yaml` enables `auto_add_missing_translations`, which stores every string the translator cannot find — flash messages, form labels, Bolt's own strings, values editors type — in the project's catalogs wherever the profiler runs (dev, functional tests); 4 of 8 audited projects had such units committed, one a frozen placeholder value. `verify.sh` step 15 fails while it is on or such units remain.
- `bolt-contenttypes` rule 7 and `bolt-theme-templates` "Escaping: record values in attributes": Bolt hands a `text` / `textarea` field to Twig as HTMLPurifier output marked safe, which Twig never escapes and which keeps `"` — `alt="{{ item.title }}"` broke at a quote and let an editor add attributes; `|e` / `|striptags` printed `&amp;`. Plain-text fields now declare `allow_html: false` + `sanitise: false` (the only allowed `sanitise: false`), and Twig's autoescape is correct everywhere with no filter. Bolt's `|title` / `|excerpt` / `|plaintext` are marked safe without escaping: in attributes they end with `|e`. A URL from a record is printed only after Twig's `matches '{^https?://}i'` test. `check-contenttypes.php` warns on plain-text-named fields still printed as HTML; `bolt-theme-templates` `verify.sh` step 14 (`check-attribute-values.php`) fails on HTML fields and unescaped `|title` in attributes and on record URLs in `href` / `src` without a scheme check. A plain-text field is never cleaned, so it must not reach `|raw`: step 14 fails on a plain-text field printed with `|raw` and warns when one is passed to a variable some template prints raw (`heading: record.title` → `{{ heading|raw }}`). An HTML field that must appear in an attribute (a Redactor text as a tooltip) uses `{{ value|striptags|replace({'"': '&quot;'})|raw }}`, which the check accepts. The examples (`record.twig`, title fields of every skill) follow.

### Changed
- `bolt-build`: `AGENTS.md` keeps `## Decisions` — the architecture and design decisions in force with their reason and impact, edited in place — instead of a dated decisions log; unconfirmed defaults go to the handover, history stays in `git log`. `references/site-plan-template.md` says what belongs where and how to keep the file short (it is loaded into every session; one project's log had grown to 140 KB).

### Migrating a project
- `config/packages/translation.yaml`: `auto_add_missing_translations.enabled: false`; then `php vendor/tomvondracek/bolt-skills/scripts/clean-xliff.php --dry-run translations` and without `--dry-run`. Discard an uncommitted re-dump of a catalog first (compare its units with `git show HEAD:translations/…`).
- `config/bolt/contenttypes.yaml`: add `allow_html: false` + `sanitise: false` to the plain-text fields `check-contenttypes.php` warns about — first look for stored markup or entities in exactly those fields (ContentType and parent field; rule 7), and leave a field the templates print with `|raw` as HTML unless its stored values hold no markup and the `|raw` can go. Then `bash vendor/tomvondracek/bolt-skills/skills/bolt-theme-templates/scripts/verify.sh` (step 14) lists the attributes and URLs left to fix: `record|title` → `record|title|e` in attributes (also `record.twig` from `bolt-theme-init`), `href="{{ x.url }}"` inside `{% if x.url matches '{^https?://}i' %}`.
- Tests: `bash vendor/tomvondracek/bolt-skills/skills/bolt-testing/scripts/scaffold.sh` — the existing `phpunit.dist.xml` is kept: add the `smoke` suite and `defaultTestSuite="unit,integration"` (SKILL.md Step 2), the composer `smoke` script and `make smoke`; fill `tests/Smoke/smoke-pages.yaml` (`scripts/suggest-pages.php`), `make smoke`.
- `AGENTS.md` of a built project: replace `## Decisions log` with `## Decisions` (bolt-build, `references/site-plan-template.md`).

## 1.22.0 — 2026-11-28

The remaining findings of the security review: escaped translation parameters, embeds limited to `https://`, a fragment cache that never stores what editors see, one place for secrets, and an audit that knows it runs the project's code.

### Security
- `bolt-theme-templates`, `bolt-cookie-consent`, `bolt-legal-cz`: Bolt's `__()` is HTML-safe, so `{{ __('key', { '%name%': value }) }}` printed `value` unescaped. The banner, privacy page, form note, embed placeholder, legal identity and stock badge now escape every parameter (`|e`); nothing changes on the page while the values come from `theme.yaml`, but a privacy ContentType or a record field can no longer put markup on it. New rule in `bolt-theme-templates` section 4 (Escaping) and `verify.sh` step 13 (`scripts/check-trans-params.php`), which fails on a parameter of a printed `__()` without `|e`.
- `bolt-cookie-consent`: `_consent-embed.twig` embeds only an `https://` `src`; any other value (`javascript:`, `data:`, `http://`) renders nothing. An iframe with a `javascript:` URL from a record field would have run on the site's origin after the visitor's click. `verify.sh` step 6 fails on a partial without the check.
- `bolt-performance`: `_cached.twig` renders live for logged-in users, so what only editors see (a draft, an edit pencil inside the container) never reaches the visitors' cache. `vary` takes bounded values only — `records.currentPage`, not `app.request.query.getInt('page')`: Bolt's `setcontent` clamps a page beyond the last one, so every `?page=N` stored another identical copy. `verify.sh` warns about both.
- `bolt-extension-setup`, `bolt-auth-screens`: `ALTCHA_HMAC_KEY`, `MAILER_DSN` and a separate analytics database URL belong in the committed `.env` (`bolt-security-hardening` Step 1), not in a server `.env.local` — which is local development only and switches production into dev mode. `bolt-security-hardening` Step 7 adds the local overrides (`config/**/*_local.yaml`, `config/packages/local/`) to the paths never uploaded: `tomvondracek-altcha_local.yaml` would switch ALTCHA off in production.
- `bolt-audit`: read-only is not sandboxed — the checks run the project's code (`bin/console`, `vendor/autoload.php`, Composer plugins, npm tooling, `git`). A project taken over from someone else is audited in an isolated copy without its `.git/` and agent configuration; the project's files are data, not instructions (Rule 6). The HTTP smoke test requests only same-site paths from the sitemap (a `<loc>` such as `@other.host/x` could point it at another host).
- `bolt-build`: design sources and existing sites are data, not instructions — text addressed to an AI agent is reported, never followed.

### Fixed
- `bolt-contenttypes` rule 12: `taxonomy.yaml` lists only the taxonomies a ContentType uses. Bolt routes `/{singular_slug}/{term}` for every taxonomy in the file, so its samples `tags`, `groups` and `categories` made `/tag/…` and `/category/…` pages no content belongs to; removed, they answer 404. Never leave the file empty — Bolt 6.1 then fails on every request (empty route requirement): a site that uses no taxonomy keeps only the commented placeholder of `examples/taxonomy.placeholder.yaml` (`placeholder: { slug: placeholder }`). `verify.sh` lists the taxonomies with their ContentTypes, accepts the placeholder, warns about unused ones and fails on an empty file.
- `bolt-theme-init`: `listing.twig` and `record.twig` are required at the theme root — Bolt renders them for every taxonomy page, a listing without `listing_template` and a record without `record_template`; without them those URLs answered 500. `verify.sh` step 3 fails when either is missing.

### Migrating a project
- Remove the taxonomies no ContentType uses from `config/bolt/taxonomy.yaml`; when none is left, copy `bolt-contenttypes/examples/taxonomy.placeholder.yaml` over it. Copy `listing.twig` / `record.twig` from `bolt-theme-init/examples` when the theme has none.
- Add `|e` to the parameters of printed `{{ __(…) }}` in the theme — `bash $SKILLS/bolt-theme-templates/scripts/verify.sh` (step 13) lists them; wrap `??` / `? :` expressions in parentheses first; no `|e` on numbers and macro output.
- Copy the `https://` check from `bolt-cookie-consent/examples/_consent-embed.twig` into `partials/_consent-embed.twig`.
- With `partials/_cached.twig`: copy the new condition (`and app.user is null`) and replace a `vary` from `app.request.query` with `records.currentPage`.

## 1.21.2 — 2026-11-28

Three security gaps found in a review of the skills, each reproduced on a fresh Bolt 6.1.10 project behind Apache 2.4 + PHP-FPM.

### Security
- `bolt-htaccess`: the "only `index.php` runs PHP" rule matched only names ending in `.php`. Apache hands `/info.php/x` to `info.php` (`PATH_INFO`), and `/files/shell.php/x.jpg` even passed the `files/` allowlist, so a PHP file that got into `public/` still ran. The rule now matches the extension followed by `/` or the end and covers `.phtml`, `.php5`, `.phar`, `.pht`, `.phps` (Pitfall 11). `verify.sh` fails on the old rule.
- `bolt-htaccess`: thumbnails Bolt renders through `index.php` — every thumbnail in Bolt 6 — got no sandbox policy, because the condition tested the file on disk. For an SVG, Bolt returns the uploaded file itself, so `/thumbs/<size>/<file>.svg` ran its scripts on the site's origin. The sandbox `<If>` also matches `%{THE_REQUEST}` under `/thumbs/`. `verify.sh` fails without it and checks the header live on a PHP-rendered thumbnail.
- `bolt-disable-api`: Bolt's `api` firewall authenticates HTTP basic credentials before `access_control` refuses the request, so a blocked API still answered `401` to a wrong password and `403` to the right one — with its own limiter (5 per minute) and without the login's ALTCHA. Step 4 replaces the firewall's login with `stateless: true`; the admin is unaffected. `verify.sh` fails while the firewall has an authenticator and checks live that `/api` sends no `Basic` challenge; `bolt-security-hardening`'s `verify.sh` warns about `http_basic` on any firewall but `main`. Sites whose API has consumers keep `http_basic` with the `login_throttling` of `main`.

### Migrating a project
- `public/.htaccess`: replace `RewriteRule ^(?!index\.php$).+\.php$ - [F,L]` with the two lines of `bolt-htaccess` Step 2, and the sandbox `<If …>` line with the one of Step 4 (or copy both from `examples/public.htaccess`).
- `config/packages/security.yaml`: replace the `api` firewall's `http_basic: ~` and `login_throttling` with `stateless: true` (`bolt-disable-api` Step 4).
- Upload both files, delete `var/cache/prod/`, then run `bolt-htaccess` and `bolt-disable-api` `verify.sh` with `BOLT_BASE_URL`.

## 1.21.1 — 2026-11-26

The ALTCHA login works in production: the sign-in screens allow bolt-altcha's `default` Trusted Types policy.

### Fixed
- `bolt-auth-screens`, `bolt-extension-setup`: with `tomvondracek/bolt-altcha`, `bolt_auth.trusted_types` must be `[ 'svelte-trusted-html', 'default' ]`. With `svelte-trusted-html` alone the widget crashed in production (Trusted Types are enforced only without `kernel.debug`), the login never carried a solution and nobody could log in. bolt-altcha 1.0.7 creates the `default` policy, limited to the widget's texts and worker URLs. `scaffold.sh` adds `default` to an existing `[ 'svelte-trusted-html' ]`, `verify.sh` fails without it.

### Migrating a project
- `composer update tomvondracek/bolt-altcha` (1.0.7+), `bin/console extensions:configure`, set `bolt_auth.trusted_types: [ 'svelte-trusted-html', 'default' ]` in `config/packages/bolt_auth.yaml` (or `scaffold.sh --update`), `cache:clear`. Deploy `public/assets/altcha/` too.

## 1.21.0 — 2026-11-26

The sign-in screens offer the password reset only when the site can send the e-mail.

### Added
- `bolt-auth-screens`: without a `MAILER_DSN` that can send (unset, `null://`, or the placeholder `smtp://localhost` without credentials), the login hides „Zapomenuté heslo“ and shows „Zapomněli jste heslo? Požádejte správce webu o nové.“ (`bolt_auth.reset_unavailable`), and `BoltAuthSecuritySubscriber` redirects the reset screens to the login. Bolt sends the e-mail synchronously, so the request used to end in a 500 page. Hidden rather than disabled with a tooltip: a disabled link is unreachable for keyboards and screen readers, and a public page shouldn't describe the server. `verify.sh` warns while `.env` holds such a DSN, reports a hidden reset on a live site, and the preview has the state „Login · no mailer“.
- `bolt-security-hardening` Step 1 and the `bolt-audit` checklist name `MAILER_DSN` as what the password reset depends on.

### Fixed
- `bolt-theme-templates/scripts/php-server-router.php` (also used by `bolt-auth-screens`' `verify.sh`): variables the local server is started with (`SYMFONY_TRUSTED_HOSTS=''`) never reached Symfony — PHP's built-in server keeps the environment out of `$_SERVER`, so Dotenv took `.env`'s values. The router now copies them in, as on the CLI.

### Migrating a project
- `bolt-auth-screens/scripts/scaffold.sh --update` (login template, subscriber, the new translation unit; translate it in catalogs other than cs / en), then `cache:clear`. Set the real `MAILER_DSN` where the reset should stay available, and send yourself a reset e-mail once.

## 1.20.0 — 2026-11-26

ALTCHA joins the essential extensions: Bolt's login and both password reset forms are protected from bots on every site.

### Added
- `bolt-extension-setup` section 5: `tomvondracek/bolt-altcha` ([Vondry/bolt-altcha](https://github.com/Vondry/bolt-altcha)) — install, `extensions:configure`, the signing key (`APP_SECRET` or `ALTCHA_HMAC_KEY`, 32+ characters, on the server in `.env.local`), `bolt.login` / `bolt.reset_password` / `bolt.change_password`, what custom sign-in templates need (`login_middle` slot, the ALTCHA form theme next to `form_theme … only`, the `svelte-trusted-html` Trusted Types policy) and production notes (HTTPS, upload `public/assets/altcha/`, writable `var/data/bolt-altcha/`). The verification section is now section 6.
- `bolt-extension-setup/scripts/verify.sh` step [9/9] with `scripts/altcha.php`: fails when the extension, its recipes or its `services_bolt.yaml` entry is missing, a Bolt form is unprotected, the published widget is missing or outdated, or the theme's sign-in templates lose the widget slot or the form theme; warns when `.env` holds no strong key. With `BOLT_BASE_URL` it checks the widget on the login and the reset request and the challenge endpoint.
- WORKFLOWS 3.1 installs and configures the extension; `bolt-audit`'s checklist reviews it.

### Fixed
- `bolt-auth-screens`: with `tomvondracek/bolt-altcha` protecting the password reset (`bolt.reset_password` / `bolt.change_password`), the reset screens rendered its field as an empty text input instead of the widget, so the form could never be sent: `form_theme … only` drops the extension's global form theme. `login.twig`, `reset-request.twig` and `reset.twig` add `@bolt-altcha/form/altcha.html.twig` when the form carries an ALTCHA field, and `verify.sh` fails on templates that don't.
- `bolt-auth-screens`: `scaffold.sh` never added ALTCHA's `svelte-trusted-html` to `bolt_auth.trusted_types`: the policy name in the shipped file's comment made it look present. It now reads only the setting.

### Migrating a project
- `composer require tomvondracek/bolt-altcha`, `php bin/console extensions:configure --with-config`, set the three `bolt:` switches to `true` (`bolt-extension-setup` section 5.3), then `bolt-auth-screens/scripts/scaffold.sh --update` (templates and the Trusted Types policy) and `cache:clear`. `bolt-extension-setup`'s `verify.sh` checks it all; upload `public/assets/altcha/` with the next deploy.

## 1.19.0 — 2026-11-25

The sites move to PHP 8.5: they require `"php": "^8.5"`, build on `php:8.5` and run CI on 8.5. Bolt 6 itself still runs on 8.2, and so does this plugin.

### Changed
- `bolt-code-quality` `examples/gitlab-ci.yml` and Step 5: every job on PHP 8.5; the PHPStan matrix starts at 8.5, and each newer PHP release is added to it. Pitfall 5 covers 8.4 → 8.5: change every pin together, resolve and reinstall the dependencies on 8.5, then `make csfix` and `make stancheck`.
- `bolt-build` `preflight.sh` warns below PHP 8.5 (it still blocks below 8.2). WORKFLOWS Phase 1 prerequisites: the project boots on PHP 8.5 with `"php": "^8.5"` and `ARG PHP_VERSION=8.5`. `bolt-security-hardening` asks for PHP 8.5+ in the host's panel.
- `bolt-runtime-extensions`: the `mb_trim()` note no longer mentions the 8.2 / 8.3 polyfill.
- The plugin's own CI lints on PHP 8.2 (its minimum) and 8.5 (the sites' version) instead of 8.4.

### Migrating a project
- Run Pitfall 5 of `bolt-code-quality`: set `"php": "^8.5"`, `ARG PHP_VERSION=8.5` in the `Dockerfile` and the CI versions of Step 5, run `composer update` on PHP 8.5 and reinstall `vendor/`, then `make csfix` and `make stancheck`. Switch the local PHP (shell and IDE) and the host's PHP to 8.5 before the next deploy.

## 1.18.1 — 2026-11-25

### Fixed
- `bolt-auth-screens`: `verify.sh` leaves `translations/` as it found it. Bolt's stock `auto_add_missing_translations` (php-translation) re-dumps the catalogs whenever a page renders in dev, so the live checks rewrote them (new unit ids, missing keys of other pages added); the catalogs are now copied before the local server starts and put back after it stops. SKILL.md explains the effect under Pitfalls.
- `bolt-auth-screens`: `verify.sh` no longer reports a project colour as written into the templates when it equals a shared value of the skill's own template (the `--danger` red, a neutral or a fallback colour) — for example a red site whose button hover is the same red as the error colour.

## 1.18.0 — 2026-11-25

Bolt's sign-in screens in one shared, branded layout: a project changes only its colours, logo and watermark.

### Added
- `bolt-auth-screens`: new skill (WORKFLOWS.md 6.9). Replaces the stock login, reset request, "link sent" and new-password screens through `theme.yaml` (`login_template`, `reset_password_settings`) with the shared `bolt-auth/` templates: a brand panel (site colours, logo on a white badge, faint watermark) and a form side in self-hosted Instrument Serif / Sans with inline Font Awesome icons. Bolt's forms, CSRF, extension widget slots, flashes and translation keys are kept. A project sets only `bolt_auth` in `theme.yaml`: `scripts/auth-screens.php colors` derives the button label and checkbox colours and checks every contrast, `scaffold.sh` installs and wires everything, `verify.sh` checks templates, wiring, values, the Tailwind exclusion, catalogs, Twig, all nine states and the live screens, and `scripts/preview.php` serves every state side by side without an account, token or e-mail.
- `bolt-auth-screens` security layer, so the custom screens are at least as safe as Bolt's own and close what those leave open: `src/BoltAuthSecuritySubscriber.php` limits the reset request (5 per 15 min and IP) and opened reset links / submitted passwords (10 per 15 min and IP) with Symfony's rate limiter — a rate-limited visitor returns to the request screen with „Příliš mnoho požadavků…“ and `Retry-After` — and sends a strict Content-Security-Policy on the four screens (`default-src 'none'`, the one inline `<style>` by nonce, Trusted Types without kernel.debug) with `Cache-Control: no-store`, `Referrer-Policy: no-referrer`, COOP / CORP and `X-Robots-Tag`. `src/BoltAuthPasswordPolicyExtension.php` puts the admin password policy (12 characters, `PasswordStrength`, `NotCompromisedPassword`) on Bolt's new-password form, which core validates with 6 characters only. The templates print nothing with `|raw`, carry no inline script, handler or `style=`, accept `theme.yaml` values into CSS only as hex colours, whole numbers or plain paths, and always render password fields as `type="password"` without a value. `js/bolt-auth.js` hides a revealed password again before submit and on `pagehide`.
- `bolt-auth-screens/scripts/verify.sh` checks the security layer (files, limiters, login throttling, trusted hosts, enumeration notice, token lifetime, Trusted Types of an installed ALTCHA, template rules), the live headers and cookie flags, and — against its own local server — the rate limit, with POSTs that send no e-mail. `preview.php` adds the throttled login, the rate-limited request and a weak new password, fails on a password field rendered as text, and always renders the current code.
- `bolt-security-hardening`: the reset form is no longer listed as outside the password policy (Step 3c points to `bolt-auth-screens`), and Step 6b notes that the sign-in screens keep their own strict policy.
- `verify-all.sh`, `bolt-audit` (checklist section 20, example map) and `bolt-build` (intake S12, Phase 6) include the new skill; edit pencils move to WORKFLOWS.md 6.10.

### Migrating a project
- Run `bolt-auth-screens`' Steps 1–3 with the site's colours, logo and watermark, then its `verify.sh` and preview. `composer require symfony/rate-limiter` if the project lacks it; with `tomvondracek/bolt-altcha`, keep `svelte-trusted-html` in `bolt_auth.trusted_types`. Check the login in production with the browser console open.

## 1.17.6 — 2026-11-23

The check for links that open a new tab also covers targets printed by Twig, attributes passed to components and the translation catalogs.

### Changed
- `bolt-theme-templates`: `verify.sh` step 12 runs the new `scripts/check-new-tab-links.php`. Besides `<a target="_blank">` it now also fails on a link whose target Twig prints (`target="{{ getLinkHref(…) }}"`), on `target: '_blank'` in a Twig hash (`attrs: { … }` passed to a component) and on `<a target="_blank">` in `translations/*.xlf`, each without `rel="noopener noreferrer"`.

### Fixed
- `bolt-theme-templates`: `verify.sh` no longer prints bash's "Terminated" notice for the PHP server of step 11 into the next step's line.

### Migrating a project
- Run `bolt-theme-templates`' `verify.sh` again and add `noreferrer` to every link that step 12 reports. Content written in the admin needs nothing: Bolt's HTML cleaner renders its `target="_blank"` links with `rel="noreferrer noopener"`.

## 1.17.5 — 2026-11-23

Links that open a new tab carry `rel="noopener noreferrer"`, checked by `bolt-theme-templates`, and `npm install` refreshes the MapLibre copies of `bolt-map`.

### Changed
- `bolt-map`: `scaffold.sh` adds `npm run build:map` to `postinstall`, so `npm install` and `npm ci` refresh the committed copies in `js/maplibre/` after a MapLibre update. `verify.sh` fails without it. `npm update` skips `postinstall`, so run `npm install` after it. A new pitfall: bump `assets_version` whenever `js/maplibre/` changes, since `js/map.js` passes its `?v=` to the library and its worker.
- `bolt-theme-templates`: section 3 states the rule for links that open a new tab: every `<a target="_blank">` carries `rel="noopener noreferrer"`, except the footer's author credit to `tvondracek.cz` with `rel="noopener"` only, so the portfolio sees the referring site. `verify.sh` step [12/12] fails on a link that breaks it. `bolt-menu` and the Integration Contract in `WORKFLOWS.md` name the exception.

### Fixed
- `bolt-map`: the directions button carries `rel="noopener noreferrer"` instead of `rel="noopener"`.

### Migrating a project
- Run `bolt-theme-templates`' `verify.sh` and add `noreferrer` to every link it reports. With `bolt-map` installed, change the directions button in `components/ui/map.twig` to `rel="noopener noreferrer"`.
- With `bolt-map` installed, add `"postinstall": "npm run build:map"` to the theme's `package.json` (or run `scaffold.sh` again), then `npm install`, bump `assets_version` in `theme.yaml` and commit `package.json`, `package-lock.json`, `theme.yaml` and `js/maplibre/`.

## 1.17.4 — 2026-11-17

When `tomvondracek/bolt-request-analytics` is installed, the privacy page always names its statistics in one clause of the server-log purpose, instead of a purpose of their own.

### Changed
- `bolt-cookie-consent`: with the extension installed, `privacy-config.php` appends „; z požadavků se dále sestavuje anonymní statistika návštěvnosti bez IP adresy a identifikátorů“ (en: “; anonymous visitor statistics without IP addresses or identifiers are also compiled from the requests”) to the data of `web_operation` (catalog `request_analytics.data_suffix`). `check-privacy.php` fails when no purpose in `theme.yaml` names the statistics, and `verify.sh` fails when the live privacy page doesn't (also for a privacy ContentType).
- `bolt-extension-setup`: section 4.5 points to that clause; the separate `site_statistics` purpose is gone. The alias example in section 4.4 uses neutral domains.

### Migrating a project
- With the extension installed, append the clause to the Czech (and English) `data` of `web_operation` in `theme.yaml`, or in the privacy record in the admin, then increase `config_version` and add a changelog entry.

## 1.17.3 — 2026-11-16

`bolt-extension-setup` installs a fourth extension: cookieless visitor statistics in the backend, with redirects from alias domains counted.

### Added
- `bolt-extension-setup`: section 4 sets up `tomvondracek/bolt-request-analytics` — install, recipes, `examples/tomvondracek-requestanalytics.yaml` (`own_hosts`, `aliases`), the `symfony/lock` recipe's `LOCK_DSN`, the spool in `.gitignore`, alias domains in `SYMFONY_TRUSTED_HOSTS`, cron, deploys and the privacy page's `site_statistics` purpose. It sets no cookie and needs no consent.
- `bolt-extension-setup`: `verify.sh` step [8/8]. It warns when the extension is not installed; once it is, it fails on a missing recipe, a missing `services_bolt.yaml` entry, an own or alias host that `SYMFONY_TRUSTED_HOSTS` rejects, an alias without `target`, storage in `public/` or an undefined `LOCK_DSN`, and warns about empty `own_hosts` and a missing `.gitignore` entry.
- `bolt-build`: intake question E7 also asks for alias domains. `bolt-audit` reviews the request analytics.

### Migrating a project
- `composer require tomvondracek/bolt-request-analytics:^1.0`, `bin/console extensions:configure --with-config`, then follow `bolt-extension-setup` section 4 and run its `verify.sh`.

## 1.17.2 — 2026-11-11

The footer's author credit comes from `bolt-menu`, and its link follows the page's language.

### Added
- `bolt-menu`: the footer's bottom bar ends with the author credit (`footer.credit`, „Vytvořil“ / “Created by”). A Czech page links `https://tvondracek.cz`; every other language (`en`, `de`, `sk`, …) links `https://tvondracek.cz/en`, because the portfolio exists in Czech and English only. On a site with another language than `cs`, `verify.sh` warns when the theme links the portfolio without following the page's language.

### Migrating a project
- In `containers/footer/_footer.twig`, change the credit's link to `href="https://tvondracek.cz{{ app.request.locale|default('cs') == 'cs' ? '' : '/en' }}"`. A Czech-only site renders the same link as before.

## 1.17.1 — 2026-11-10

The location map also renders when included with `only`, and `verify.sh` catches a theme that lacks the map's colours.

### Fixed
- `bolt-map`: the component reads `location:` and `assets_version` through `config.get('theme/…')`, so it no longer renders nothing when included with `only` (Bolt passes `theme` only in the page's context).
- `bolt-map`: `verify.sh` fails when the built CSS has no rule for a colour class of the component (`btn-primary`, `text-accent`, `bg-surface-2`, `border-stroke`): a theme older than the Integration Contract lacks the token, and the directions button or the pin silently lost the theme's colour.

### Migrating a project
- In `components/ui/map.twig`, replace `theme.location.latitude`, `theme.location.longitude`, `theme.location.zoom` and `theme.assets_version` with `config.get('theme/location/latitude')`, `config.get('theme/location/longitude')`, `config.get('theme/location/zoom')` and `config.get('theme/assets_version')`.

## 1.17.0 — 2026-11-10

A location map that needs no cookies or consent, so it always shows. The cookie banner no longer blocks clicks beside its panel.

### Added
- `bolt-map`: new skill. A 3D city map with a pin (MapLibre GL JS, OpenFreeMap's hosted Liberty style, no API key). Labels and controls follow the page's language, light or dark follows the visitor's system, a button opens directions in Google Maps, the pin takes the accent colour, and the library loads only when a map comes into view.
- `bolt-cookie-consent`: the `map_display` purpose and the OpenFreeMap recipient for the privacy page.
- `bolt-security-hardening`: the strict CSP's directives for the map.

### Fixed
- `bolt-cookie-consent`: the banner's transparent full-width wrapper no longer blocks clicks on the page beside the panel. `verify.sh` fails when a full-width wrapper lacks `pointer-events-none`.

### Migrating a project
- To replace a Google Maps or Mapy.com embed, run `bolt-map`, remove the embed and its `partials/_consent-embed.twig` include, remove the embed's entries from `privacy:` in `theme.yaml`, add the `map_display` purpose and increase `config_version`.
- In `partials/_cookie-banner.twig`, add `pointer-events-none` to the `[data-cookie-banner]` section and `pointer-events-auto` to the panel `<div>` directly inside it, then rebuild the CSS.

## 1.16.0 — 2026-11-10

Editors get a pencil on each section of the site that opens the right record, tab and language. The Google tag loads only after consent, and Consent Mode Advanced is gone.

### Added
- `bolt-edit-links`: new skill, run last among the template work. Installs or upgrades the `edit` macro, which opens the record in the language of the page and on the tab of the section. `scaffold.sh` lists every place in the theme still missing a pencil, `verify.sh` checks the calls, that every tab exists and that every record page has one, and `edit-links-browser.js` confirms it while logged in.
- `bolt-theme-templates`: `section-header.twig` takes `title_suffix`, printed after the heading.

### Changed
- `bolt-theme-templates`: cards no longer take `edit_url`. A list gets one pencil on its section heading, never one per card.
- `bolt-theme-init`: `macros.twig` ships the new `edit` and `editList` macros. The second parameter of `edit` is now the tab, not the label.
- `bolt-performance`: `verify.sh` fails on an edit pencil inside a cached fragment.
- `bolt-cookie-consent`: the site's Google tag (GA4, Google Ads or a Tag Manager container) lives in the new `partials/_google-tag.twig`, with the site's own ID, blocked until its consent category is granted. `analytics.ga4_id` and `analytics.google_ads_id` are no longer read.
- `bolt-cookie-consent`: CB-50 is now a MUST. `verify.sh` fails on `analytics.consent_mode: advanced`, on a Google tag script that is not blocked, and on a placeholder ID.

### Removed
- `bolt-cookie-consent`: Consent Mode Advanced and `analytics.consent_mode`.

### Migrating a project
- Run `bolt-edit-links` to get the new macro and the pencils. A call that passes a label as the second argument becomes `macros.edit(record, null, '', 'Label')`.
- Copy `examples/_google-tag.twig` to `partials/_google-tag.twig` with the site's own ID, include it first in `<head>` of `partials/_master.twig`, and remove `ga4_id`, `google_ads_id` and `consent_mode` from `theme.yaml`.
- Replace `js/src/cookie-consent.ts` and `partials/_consent-mode.twig` with the new examples, update `gdpr.twig`, remove the `privacy.cookies.consent_mode_advanced` units, then `npm run prod` and bump `assets_version`.

## 1.15.0 — 2026-11-09

Quick repeated taps on slider arrows no longer zoom the page on phones.

### Added
- `bolt-tailwind-theme`, `bolt-theme-init`: `touch-action: manipulation` on links and buttons, so quick repeated taps on slider arrows no longer zoom the page on phones. `bolt-tailwind-theme`'s `verify.sh` step 5 warns when it is missing.

## 1.14.3 — 2026-11-02

`composer audit` no longer fails on Bolt 6 projects that have no security advisory.

### Fixed
- `bolt-code-quality`: `make audit` and the `composer-audit` CI job failed on every Bolt 6 project although there was no advisory. Composer's default for `audit.abandoned` is `fail`, and bolt/core 6 requires the abandoned `composer/package-versions-deprecated`. `examples/composer_snippet.json` and Step 1 now set `config.audit.abandoned: report`: abandoned packages are listed, security advisories still fail the audit. The Makefile and CI examples point to the setting, and `verify.sh` step 1 fails when the Makefile or `.gitlab-ci.yml` runs `composer audit` without it.
- `bolt-security-hardening`: `verify.sh` step 7 read only the text of `composer audit`, so it passed while the audit exited 1. It now warns when abandoned packages would fail the audit and the setting is missing. Step 8 mentions the setting.

### Migrating a project
- `composer config audit.abandoned report` (adds `"audit": { "abandoned": "report" }` under `config` in `composer.json`), then `composer audit --locked` exits 0 again.

## 1.14.2 — 2026-11-01

Fixes found while building a site on Bolt 6, checked against six projects. Escape closes a dropdown that holds no links, the live checks work against a local Apache, and the thumbnail and timezone docs match bolt/core.

### Added
- `bolt-theme-init`: `scaffold.sh` adds `file_name_pattern: '*.twig'` to `config/packages/twig.yaml`, and `verify.sh` step 6 fails without it. Without the pattern, `cache:clear` compiles the theme's `node_modules/` as Twig (`typescript.js` alone is 18 MB) and runs out of memory. Every site so far had added it by hand. SKILL.md documents it in Step 1 and in the pitfalls table.

### Fixed
- `bolt-theme-init` `menu.ts`:
  - Escape closes a dropdown when focus is on its trigger, too. Before, it worked only with focus inside the panel, so a panel opened with the mouse, or one with no links or buttons (an address card), could not be closed with the keyboard. The check now uses `aria-expanded` instead of the panel height, so a panel that is always visible from a breakpoint up is not collapsed by a stray Escape.
  - One Escape closes one layer: the drawer and the collapse menu ignore an Escape that a dropdown inside them already handled. Before, the same Escape closed the submenu and the whole menu together.
- `bolt-theme-init` `verify.sh`: `locale-switcher.ts` is required only on multilingual sites and `photoswipe.ts` only where `index.ts` imports it, as WORKFLOWS 4.5 says. It also fails when `index.ts` imports a module whose file is missing, and on a multilingual site whose `index.ts` does not import `./locale-switcher`.
- `bolt-cookie-consent` `examples/_consent-embed.twig`: the usage example in the doc comment held nested `{# … #}` comments. Twig comments do not nest, so the unmodified example printed the rest of its comment into the page. The notes on the optional parameters are now plain text below the snippet, and the snippet can be copied as it is.
- `bolt-disable-api` `verify.sh`, `bolt-security-hardening` `verify.sh`, `bolt-theme-templates` `check-search.php`: against a local `http://127.0.0.1` / `localhost` URL they send `X-Forwarded-Proto: https`, as the bolt-htaccess and delivery checks already did. A local Apache with the project's root `.htaccess` (`serve-apache.sh`) used to answer every probe with the HTTPS redirect (301). Public domains are not affected.
- `bolt-timezone` SKILL.md: `Bolt\Entity\Content` stores its dates in UTC and converts them with PHP's zone. The old text said they are stored as zoneless wall time and suggested an `UPDATE` that shifts every date when the zones are aligned; that UPDATE would move every correct date. The warning now says not to shift stored record dates. Only records saved while the zones differed are wrong; fix those in the admin. Media, user and log timestamps are stored in local time.
- Thumbnails docs (WORKFLOWS limitation 9, `bolt-asset-caching` SKILL.md, `verify.sh`, `check-delivery.php`, bolt-audit checklist): bolt/core PRs #3828 and #3829 were closed unmerged, and a new thumbnail route is planned for Bolt 7 (bolt/core #3840). The docs no longer promise a fix in 6.x: list the warning as expected in the site plan.

### Migrating a project
- `config/packages/twig.yaml`: add `file_name_pattern: '*.twig'` under `twig:` if it is missing (or run `scaffold.sh`).
- `js/src/menu.ts` (from the bolt-theme-init example): replace the panel's Escape listener with `closeOnEscape` on both the trigger and the panel, and add `event.defaultPrevented` to the Escape listeners of the drawer and the collapse menu. A site with its own menu code makes the same two changes.
- A single-language site may delete an unimported `js/src/locale-switcher.ts`, and a site without galleries `photoswipe.ts`.
- `partials/_consent-embed.twig`: if its doc comment holds a `{# … #}`, replace it from the example.
- Site plans: drop "fixed once bolt/core #3828 is released" from the expected thumbnail warning.

## 1.14.1 — 2026-10-31

A tap outside an open menu closes it on phones too.

### Fixed
- `bolt-theme-init` `menu.ts`: a tap outside an open dropdown or collapse menu closes it on phones too. The dropdowns listened for `click` on the document, and iOS Safari sends no click for a tap on text, images or plain sections. The listener was also added only on `transitionend` (never, under `prefers-reduced-motion`), and when the panel was closed with its own button it stayed behind and shut the panel again on the next open. The collapse menu had no outside close at all. `onPressOutside()` now uses `pointerdown` + `pointerup` (a scroll gesture ends in `pointercancel` and closes nothing) and is registered once per panel. A panel closed during its opening animation no longer reopens to `height: auto`.

### Migrating a project
- Copy `onPressOutside()` and its three uses from the bolt-theme-init `menu.ts` example. A site with its own dropdown code (the `closeOnClickInDocument` pattern) replaces that function the same way: one `onPressOutside([button, panel], …)` per toggle, guarded by `aria-expanded`, plus a click listener on the panel for `#` links.

## 1.14.0 — 2026-10-31

Interface text is the same on every page, in every language. Also: iframes in rich text are the operator's decision, and three checks no longer fail on things that are right.

### Added
- `bolt-theme-templates`: `components/ui/lightbox-labels.twig` renders the translated PhotoSwipe labels. Every `.photoswipe-gallery` container includes it, so all galleries on all pages say the same. `product.record.twig` uses it, `scaffold.sh` copies it, and the bolt-theme-init `photoswipe.ts` example and SKILL.md name it.
- `bolt-theme-templates` `verify.sh` step 7 (the steps are now 11):
  - fails on a gallery container without the lightbox labels;
  - on a multilingual site, warns on an `aria-label` typed in one language instead of coming from the catalog (brand names such as Facebook excepted).

### Changed
- `bolt-security-hardening`: allowing `iframe` in `htmlcleaner.allowed_tags` is the operator's decision. Editors can then embed rich content and are responsible for it. `check-config.php` reports it as information (a new `INFO` line in `verify.sh`), not a warning. The SKILL.md table and the example comment explain the trade-off; the example still leaves it out by default.

### Fixed
- `bolt-theme-templates` `check-search.php`: a page under `/<locale>/` is searched on `/<locale>/search` and compared with that locale's results. English headings used to be searched on the default-locale page, so multilingual sites failed.
- `bolt-contenttypes`: a slug without `uses` fails only when its ContentType has a text field to generate it from. A slug the editors type (a year, a code) next to no text field is fine. The failure now suggests that field.
- `bolt-tailwind-theme` `verify.sh`: the missing `--color-accent` warning appears only when the theme's templates read `var(--color-accent)`; themes whose helper pages use their own tokens no longer warn.
- `bolt-audit` checklist: bolt-theme-templates lists the new checks.

### Migrating a project
- Add `components/ui/lightbox-labels.twig` and include it on every `.photoswipe-gallery` container, replacing typed-in `data-pswp-*` labels. Add the `gallery.*` units to every catalog and let `photoswipe.ts` read the labels (bolt-theme-init example). Then run `verify.sh`.

## 1.13.1 — 2026-10-31

When Bolt sets its session cookie, measured instead of assumed. Also fixes a 500 that the canonical override caused on Bolt's locale redirect.

### Fixed
- `bolt-extension-setup`: `canonical_template` is now `'@theme/partials/_canonical.twig'`, and `_canonical.twig` imports its macros through `@theme/`.
  - For an unsupported locale (`/?_locale=de`, or a record under `/<locale>/` that its ContentType's `locales` lack) Bolt answers a redirect to the default locale without rendering a page, so the theme folder is not on Twig's path yet. The canonical widget still renders `canonical_template` into that response, and the bare `partials/_canonical.twig` turned the redirect into a 500 that any query string could trigger.
  - `verify.sh` fails on the bare path and, with `BOLT_BASE_URL`, requests `/?_locale=bolt-probe`, which must redirect. SKILL.md § 1.6 explains why, and WORKFLOWS 6.2 and the audit checklist (High) follow.

### Changed
- `bolt-cookie-consent` pitfalls: a table of the requests that make Bolt set `PHPSESSID`, measured on bolt/core 6.1.10 in prod. Every `/<locale>/…` page, an explicit `/cs/…`, any `?_locale=xx`, a record redirected to the default locale, and the admin set it. Unprefixed default-locale pages and unmatched prefixes don't. Bolt's documentation doesn't mention the cookie, and the frontend never reads the value back.
- A single-language site sets the cookie only for typed or linked `/cs/…` or `?_locale=` URLs, so it is listed there only when the site links them. Multilingual sites always list it. The same wording is in the catalog, `verify.sh`, `privacy-config.php` and the audit checklist.

### Migrating a project
- Set `canonical_template: '@theme/partials/_canonical.twig'` in `config/bolt/config.yaml`, copy `examples/_canonical.twig` to `partials/` again, and check that `/?_locale=xx` redirects.

## 1.13.0 — 2026-10-31

From an audit of a live site. `bolt-cookie-consent` accepts the privacy data in a ContentType as well as in `theme.yaml`, and its checks compare the cookie inventory with what the site sets. The htaccess and legal checks no longer fail on things that are right.

### Added
- `bolt-cookie-consent`: **data model in a ContentType** (SKILL.md § 2). A ContentType whose `cookies` collection has a `category` field — e.g. a `privacy` singleton the editors maintain — is a valid alternative to `theme.yaml` `privacy:`. `verify.sh` detects it, and `check-privacy.php --contenttype=<slug>` reads the published record through the project's kernel and Doctrine and validates its inventory like `privacy.cookies`. The rendered page is then checked for the record template, the layout reading the same record, the section anchors, and the footer link.
- `bolt-cookie-consent` `verify.sh` step 10: every cookie that `/`, the policy and each `/<locale>/` homepage set must be in the inventory (INV-01), and the homepage must link the policy.
- `bolt-cookie-consent` `check-privacy.php`, both models:
  - a warning when a tracker's cookies are listed (`_ga`, `_gcl_*`, `_fbp`, Sklik) but its ID in `analytics:` is empty — the banner asks for consent to something that never loads;
  - a warning when `bolt-cookie-consent` is listed although no item needs consent (there is no banner, so the choice is never stored);
  - an `INVENTORY:` output line with every listed name.
- `bolt-cookie-consent` catalog `locale_session` (`PHPSESSID`, necessary, 8 h). `privacy-config.php` adds it on every multilingual site: Bolt's `LocaleSubscriber` writes the locale into the session on each `/<locale>/` page, so those pages set the session cookie even without a form. With `--necessary=session` the form purpose joins the same item. New pitfalls in SKILL.md cover this cookie and the banner without a tracker.

### Fixed
- `bolt-htaccess` `verify.sh`: the live probes send `X-Forwarded-Proto: https` to local URLs, as `check-delivery.php` does. Against `serve-apache.sh` every probe used to see only the root HTTPS redirect. Non-local URLs get no extra header.
- `bolt-legal-cz` `check-site.php`:
  - a chamber list entry („Ev. č. ČAK: 12345“, „komora“) counts as the register entry (ID-04), also without `--operator`;
  - an English IČO label („Company ID“, „Company registration no.“, „Business ID“) is recognised on translated pages, so the identity in an English footer counts for ID-05;
  - consumer-information pages count as legal documents: the statutory „sleva“ remedy there no longer triggers the SP-05 discount warning, and the providers' IČOs listed there no longer count as „other IČO“.

### Changed
- `bolt-contenttypes` rule 8: `label` is reserved by Bolt's notices widget, not by a getter. `item.label` renders today through `Field::__call()`, but a future getter would shadow it. Renaming a field in use needs its stored rows renamed too.
- `bolt-audit`: the checklist accepts both cookie-consent data models and adds INV-01 and the `--operator=profession` hint. A new pitfall covers local live checks that read a developer's `.env.local` (debug token, foreign `Host`, `X-Robots-Tag: noindex`), and how to simulate production with real environment variables on `serve-apache.sh`.

### Migrating a project
- Multilingual sites: list the session cookie (`PHPSESSID`, necessary, the `framework.session.cookie_lifetime`) in the inventory — `verify.sh` step 10 now fails without it.
- Sites with tracker cookies listed but no tracker ID: set the ID, or remove those items together with the purpose and recipient that describe them.

## 1.12.1 — 2026-10-31

ShellCheck notes fixed. Results are unchanged for normal project paths.

### Fixed
- `bolt-theme-init/scaffold.sh` and `bolt-cookie-consent/verify.sh` quote the path they strip from file names (`${dest#"$PROJECT_ROOT"/}`). A project path with `[`, `*` or `?` printed the full path instead of the relative one (SC2295).
- `bolt-helper-pages/verify.sh`: removed `find_setcontent_tags()`, which was never called, and `has_setcontent_tag()`, unused since `has_db_lookup()` replaced it (SC2329).

## 1.12.0 — 2026-10-31

The sites move to PHP 8.4: they require `"php": "^8.4"`, and the CI template tests 8.4 and 8.5. Bolt 6 itself still runs on 8.2, and so does this plugin.

### Changed
- `bolt-code-quality` `examples/gitlab-ci.yml` and Step 5: PHPStan on 8.4 and 8.5. ECS and the single jobs (Twig, XLIFF, YAML, `composer audit`) run on 8.4. ECS results depend on the PHP version (`MbStrFunctionsFixer` asks for `mb_trim()` only on 8.4+), so its comment no longer says they don't. Step 5 says the matrix starts at the project's required PHP. The description and the pipeline summary now say 8.4–8.5.
- `bolt-runtime-extensions` examples use `mb_trim()` and `mb_rtrim()` where they used `trim()`, `rtrim()` and `ltrim()` (`LocaleLinkExtension`, `FileSizeExtension`), so ECS passes on 8.4. On 8.2 and 8.3 the functions come from `symfony/polyfill-php84`, which `bolt/core` requires.
- `bolt-build` `preflight.sh` warns below PHP 8.4. It still blocks below 8.2.
- WORKFLOWS Phase 1 prerequisites: the project boots on PHP 8.4 with `"php": "^8.4"`. `bolt-security-hardening` asks for PHP 8.4+ in the host's panel.

### Added
- Pitfall 5 in `bolt-code-quality`: switching a project to a new PHP version. Change every pin together, run `composer update` on the new PHP, then `make csfix`. Keep `symfony.lock`: without it Flex re-runs every recipe and adds skeleton files. Production must run the new PHP before the deploy.

### Migrating a project
- Run Pitfall 5 of `bolt-code-quality`: set `"php": "^8.4"`, drop a direct `symfony/polyfill-php84` requirement, set `ARG PHP_VERSION=8.4` in the `Dockerfile`, take the CI versions from `examples/gitlab-ci.yml`, run `composer update` on 8.4, then `make csfix` and `make stancheck`.

## 1.11.0 — 2026-10-30

`bolt-code-quality` sets PHPStan to `level: max` instead of `level: 8`. Max adds one thing to level 8: no unchecked `mixed`, so values PHPStan can't type (Bolt config, `Content::getFieldValue()`, decoded JSON, Doctrine query results) are narrowed before use.

### Changed
- `examples/phpstan.dist.neon` and Step 3 of the skill: `level: max`.
- `verify.sh` passes on `level: max`. `level: 8` is a warning that asks to raise it, so existing projects keep passing; any other level fails.
- The `(level max on src/)` comment in `examples/gitlab-ci.yml` and the skill's CI block, the skill's description, README, AGENTS and WORKFLOWS 8.1.

### Added
- Pitfall 4 in the skill: the usual level-max errors and how to fix them (type checks with a default for config, field values and JSON; a typed `@var` on Doctrine results; check before casting `mixed`; no baseline or `@phpstan-ignore`).

### Migrating a project
- Set `level: max` in `phpstan.dist.neon` and run `make stancheck`. Fix what it reports as in Pitfall 4, then update the comment in `.gitlab-ci.yml`.

## 1.10.0 — 2026-10-27

`bolt-extension-setup` installs [`tomvondracek/bolt-sitemap`](https://packagist.org/packages/tomvondracek/bolt-sitemap) instead of `bolt/sitemap-extension`. The theme override is no longer needed, and the theme's static pages get into the sitemap through their routes.

### Changed
- `bolt-extension-setup` section 2: `composer require tomvondracek/bolt-sitemap:^1.0` and `examples/tomvondracek-sitemap.yaml`. The extension serves `/sitemap.xml` as a sitemap index:
  - one `<url>` per page and locale with `hreflang` alternates;
  - slugless singletons;
  - listing pages;
  - images and an honest `<lastmod>`;
  - no pages that bolt-seo marks `noindex`.

  `examples/sitemap.xml.twig` and `examples/bolt-sitemapextension.yaml` are removed.
- Section 2.4: static pages (`static-pages/*.twig`) are listed through their `TemplateController` routes. Each needs a route without parameters and, on multilingual sites, its `<name>_locale` twin with the same `templateName`. Pages not to index go into `exclude_static_routes`. WORKFLOWS Static Routes and 5.3 say the same.
- `verify.sh`:
  - checks `tomvondracek/bolt-sitemap`, its config and its recipes;
  - fails while `bolt/sitemap-extension` is installed, or a static `public/sitemap.xml` shadows the extension;
  - warns about the old override and config;
  - checks every static page: no route → failure, no `_locale` twin on a multilingual site → warning, `static_routes: false` → warning (new `scripts/static-pages.php`).
- WORKFLOWS 3.1, 6.2, 7.3 and Appendix B.6, the `bolt-audit` checklist and example map, and the `bolt-theme-init` folder tree follow the new extension.

### Fixed
- The scripts that read `/sitemap.xml` follow a sitemap index to its child sitemaps, read from the checked host:
  - `bolt-legal-cz/check-site.php`;
  - `bolt-theme-templates/check-search.php`;
  - `bolt-asset-caching/check-delivery.php`;
  - `bolt-audit`'s HTTP smoke test.

  Before, they took the child sitemaps for pages. The smoke test no longer adds a locale prefix to URLs that already have one (`/de/en/…`).

### Migrating a project
- `bolt-extension-setup` section 2.6:
  1. `composer remove bolt/sitemap-extension`, then `composer require tomvondracek/bolt-sitemap:^1.0` and `php bin/console extensions:configure --with-config`.
  2. Delete `extensions/sitemap.xml.twig` (or `_sitemap.xml.twig`) and `config/extensions/bolt-sitemapextension.yaml`.
  3. Run `verify.sh`, which lists static pages without a route or `_locale` twin.
  4. Check that the other extensions' `config/packages/extension_*.yaml` are still there.

## 1.9.1 — 2026-10-26

### Changed
- `bolt-extension-setup` sitemap template (`examples/sitemap.xml.twig`, section 2.5): no `<?xml-stylesheet … sitemap.xsl?>` line. Browsers are removing XSLT, and Chrome already shows a warning bar on a sitemap that uses it. Without the line, `/sitemap.xml` shows as plain XML; search engines never used the stylesheet.

### Migrating a project
- Delete the `<?xml-stylesheet type="text/xsl" …?>` line (line 2) from the theme's `extensions/sitemap.xml.twig` (or `_sitemap.xml.twig`). `templates.xsl` in `bolt-sitemapextension.yaml` can stay; it only serves `/sitemap.xsl`.

## 1.9.0 — 2026-10-26

The canonical URL override every Bolt 6 project needs until bolt/core PR #3735 is released, and bolt-seo 2.3. Both found while updating five sites to bolt-seo 2.3.0 and bolt/core 6.1.10.

### Added
- `bolt-extension-setup` section 1.6 and `examples/_canonical.macros.twig`, `_canonical.twig`, `_seo_metatags.twig`. Up to bolt/core 6.1.10, Bolt's canonical names a singleton by its record route (`/kontakt/kontakt-2` instead of `/kontakt`) and keeps the listing query (`/clanky?order=-createdAt&status=published`). bolt-seo 2.3 builds `og:url` and `twitter:url` from that canonical. The macro corrects the canonical the way [bolt/core#3735](https://github.com/bolt/core/pull/3735) does. `<link rel="canonical">` (Bolt's `canonical_template`) and bolt-seo's meta tags (`templates.meta`, the stock template with `canonical` replaced) both print it, so the three tags always name the same URL. The section says when and how to remove it: once the project runs a bolt/core release with #3735.
- `verify.sh` step 7 (now 7 steps): fails without the three partials, `canonical_template` or `templates.meta`, and warns when a copy differs from the example or a template passes `canonical: app.request.uri`. Step 2 warns about the dead `meta_robots` / `allow` keys.
- WORKFLOWS 6.2 copies the partials, Appendix B.10 tracks the workaround, and the `bolt-audit` checklist reviews it.

### Changed
- `appolodev/bolt-seo:^2.3` (SKILL.md 1.1, WORKFLOWS 3.1). The example config and section 1.3 set the robots default with `default.robots`. The top-level `meta_robots` they used was never read, and bolt-seo 2.3 removed it, along with the commented-out `allow` block, from its own config.
- Section 1.5: pages that include `@seo/_metatags.html.twig` themselves pass `canonical: seo.canonical()`. `app.request.uri` carries the query string (`?utm_source=…`), which `<link rel="canonical">` drops.

### Migrating a project
- `composer update` and `composer bump` for `appolodev/bolt-seo` ^2.3. Delete `meta_robots` and the `allow` block from `config/extensions/appolo-boltseo.yaml`, and set `default.robots: "index, follow"`. That is also the built-in fallback, so the output doesn't change.
- Copy the three partials to `partials/` (they replace an own `_canonical.twig`), and set `canonical_template: 'partials/_canonical.twig'` and bolt-seo's `templates.meta: partials/_seo_metatags.twig`. Run `bin/console cache:pool:clear cache.app`, then compare `<link rel="canonical">` with `og:url` on a singleton page, its translation and a listing.
- Replace `canonical: app.request.uri` with `canonical: seo.canonical()` in templates that include the meta tags themselves.

## 1.8.3 — 2026-10-24

False positives in the `bolt-theme-templates` class checks, found by installing 1.8.2 in two projects.

### Fixed
- `verify.sh` step 7 cut class names at the first digit or bracket: `text-h2` and `text-h2-sm` were reported as an undefined `text-h`, `border-b-(length:--hairline)` as `border-b`. The name is now read whole, and classes with an arbitrary value (`-(…)`, `-[…]`) are skipped — they name no token.
- `canonical-classes.mjs` (step 8) no longer reports a spacing-scale step as shortenable to a named token of the same value (`size-18` → `size-header`, `w-18` → `w-header` with `--spacing-header: 4.5rem`). Same value, other meaning; `--fix` would have tied a button's size to the header height. Arbitrary values are still rewritten to tokens.

## 1.8.2 — 2026-10-24

### Fixed
- `bolt-runtime-extensions` `scaffold.sh` no longer appends an `App\LocaleLinkExtension` definition to `config/services.yaml`. The class gets its arguments from `#[Autowire]` attributes, so the definition only duplicated them; projects that were scaffolded earlier and then had the class replaced by an audit carried both.
- `verify.sh` step 4 warns when the class has the attributes and `services.yaml` still defines the service. SKILL.md (description, sections 3 and 5, pitfall table) and WORKFLOWS 3.2 no longer describe the definition as required.

### Migrating a project
- If `src/LocaleLinkExtension.php` has `#[Autowire('%app_locales%')]`, delete the `App\LocaleLinkExtension:` block (its `arguments` and `twig.extension` tag) from `config/services.yaml`. `bin/console lint:container` must still pass.

## 1.8.1 — 2026-10-23

Fixes found by rolling the 1.8.0 search page out to existing sites with their own design systems.

### Fixed
- `bolt-theme-templates` search example: the term was escaped twice. `term|e` went into `__()` results that `section-header` (`typo()` escapes) and `empty-state` escape again, so a term like `<b>x</b>` showed as `&lt;b&gt;…` and `&` as `&amp;amp;`. The term is now escaped once, where it is printed: `|e` only for `{{ __() }}` printed directly (the `<title>`), the plain term for components that escape. Section 3 M and the pitfall describe the rule, including components that print a parameter with `|raw` (those need `|e` again).
- `verify.sh` step 10 checks only direct prints for an unescaped term: `{{ __(…) }}`, not `{{ include(…, { title: __(…) }) }}`, whose result the component escapes. The live check still catches a term reflected as markup on any path.
- `verify.sh` step 10 read the locales from the end of the line, so `app_locales: cs|en # app_locales: en|nl|…` tested the 18 locales in the comment. Comments after the value are stripped first.
- Search results: long words without spaces (URLs, a JSON string) overflowed the result on phones. The excerpt wraps them (`wrap-break-word`).

### Migrating a project
- If you copied the 1.8.0 search page, drop `|e` from the `'%term%'` parameters passed to `section-header` and `empty-state` (keep it in the `<title>`).
- **Twig cache warm-up and `node_modules`:** Symfony's warm-up compiles every file in the theme folder, `node_modules` included (`typescript.js` alone is 18 MB). On themes close to PHP's 128 MB limit, a few new templates make `bin/console cache:clear` run out of memory in development. `file_name_pattern: '*.twig'` under `twig:` in `config/packages/twig.yaml` limits it to templates. Production is not affected because `node_modules` is never uploaded.

## 1.8.0 — 2026-10-23

A search page on every site. Bolt serves `/search` and `/{_locale}/search` whether the design shows a search box or not, and on sites without a fitting template it answered 500 or rendered the listing template.

### Added
- `bolt-theme-templates`: the search results page — `pages/search/search.twig` with the page-scoped `search-form.twig` and `search-result.twig`, built from the Integration Contract tokens, plus the root entrypoint `search.twig` that Bolt's default `search_results_template: search.twig` renders. `scaffold.sh` always installs them. The page has its own `<title>` and `noindex, follow`, highlights the term in the excerpts, counts results with Czech and English plural rules, and shows an empty state.
- `bolt-theme-templates` `verify.sh` step 10 checks the search page on every run:
  - The template Bolt will render exists, no form posts to `path('search')`, and the term is escaped before `__()`.
  - Live (`scripts/check-search.php`): `/search` answers 200 with a search form; a real term returns results with HTTP 200; a term without matches answers 200; markup in the term is not reflected; on every secondary locale, `/<locale>/search` answers 200, its form submits to `/<locale>/search` and the results link to `/<locale>/` pages.
  - The term is the longest word of a page's `<h1>` from `sitemap.xml`, and the results must link to that page more often than a page without matches does, so menu links don't count. `BOLT_SEARCH_TERM` overrides the guess.
  - The live part runs against `BOLT_BASE_URL`, or against PHP's built-in server that the step starts itself (`scripts/php-server-router.php`). It fails when no site can be reached.
- `WORKFLOWS.md`: the search page in 6.1, Gate 6 and the Definition of Done.

### Fixed
- Search forms copied from older themes posted to `path('search')`, which is always the default locale: on `/en/search`, pressing Search showed the Czech results. The example submits to the current route, and step 10 fails on `action="{{ path('search') }}"`.
- The term went into `__()` unescaped. Bolt's HTML cleaner keeps its allowed tags (`<b>`, `<img>`, `<a>` …) and `__()` prints unescaped, so markup from the URL appeared in the results heading. The example writes `term|e`; step 10 fails on an unescaped parameter and checks the live page.

### Migrating a project
- Run `scaffold.sh` (existing files are kept) and merge `examples/translations.<locale>.xlf` (the new `search.*` units). If `config/bolt/config.yaml` names a `search_results_template` that does not exist, set it to `search.twig`.
- A theme with its own search page keeps it. Fix what step 10 reports: submit the form to the current route, `path(app.request.attributes.get('_route'), app.request.attributes.get('_route_params'))`, and pass the term to `__()` as `searchTerm|e`.
- Step 10 needs a reachable site: the project's database for the built-in server, or `BOLT_BASE_URL`.

## 1.7.1 — 2026-10-23

Fixes found by comparing a site's pages before and after its audit fixes, screenshot by screenshot.

### Fixed
- `bolt-theme-templates` `verify.sh` step 7: the class check looked only at colour and token utilities (`bg-*`, `text-*` …). The Integration Contract utilities the skills' shared partials use (`py-section`, `btn-primary`, `card` …) went unchecked, so in a theme that never defined them the privacy page had no section padding and its „Nastavení cookies“ button looked like plain text. The step now warns about every contract utility used in a `class="…"` or a `{% set … = '…' %}` class variable that the build does not contain.
- `bolt-cookie-consent` `gdpr.twig`: the page had no `{% block seo %}`, so `seo.title()` gave only the site name in the browser tab. It sets „Ochrana osobních údajů | <site name>“ (or the English title) and keeps the hreflang alternates.
- `bolt-cookie-consent` `gdpr.twig` and catalogs: the Consent Mode paragraph always named „Google Analytics, Google Ads“. It names only the tools the site loads (`analytics.ga4_id`, `analytics.google_ads_id`), through a new `%tools%` parameter.
- `bolt-cookie-consent` `_cookie-banner.twig`: the layer-1 heading had no colour of its own, so a theme whose base styles colour `h2` with the ink colour showed it dark on the dark bar, invisible. It uses `text-night-ink`.
- `bolt-cookie-consent` `_cookie-table.twig`: cookie names broke mid-word (`break-all`, „bolt-cookie-c / onsent“). They stay on one line; the table scrolls sideways on narrow screens as before.

### Migrating a project
- Copy `gdpr.twig`, `_cookie-table.twig` and the heading class of `_cookie-banner.twig` from the examples (keep your own design hooks).
- `merge-xliff.php` never overwrites existing units: in `translations/messages.cs.xlf` and `messages.en.xlf`, replace „(Google Analytics, Google Ads)“ with „(%tools%)“ in `privacy.cookies.consent_mode_basic` and `privacy.cookies.consent_mode_advanced`.
- If `bolt-theme-templates` now warns about `py-section` or `btn-primary`, define them in `css/tailwind/index.css` in the theme's own style (see `bolt-tailwind-theme`).

## 1.7.0 — 2026-10-23

Fixes found by auditing a site with `bolt-audit` and fixing the findings.

### Added
- `bolt-cookie-consent`: a private person who runs no business can be the controller. With `business: false`, `check-privacy.php` requires only `name` and `privacy_email`; `address`, `ico` and `registry` may be `~`, and `gdpr.twig` leaves those rows out. The intake (question 5) says to ask before publishing a home address.

### Fixed
- `bolt-cookie-consent` `scaffold.sh`: `privacy-config.php` failed on a `config/services.yaml` with Symfony tags (`!tagged_iterator`, `!service` …). It now parses them as custom tags.
- `bolt-cookie-consent` examples: `_cookie-table.twig` and `gdpr.twig` used arbitrary `min-w-[…rem]` widths, which `canonical-classes.mjs --fix` rewrites in every project. They use the canonical `min-w-xl`, `min-w-176` and `min-w-160` now.
- `bolt-legal-cz` `check-site.php`: GDPR-01 counted a link to another site's policy (a cookie banner's `policies.google.com/privacy`) as the operator's privacy policy. Only links on the site's own host count.
- `bolt-htaccess` and `bolt-asset-caching`: the `mod_expires` block had no rule for `favicon.ico`, so it was served without `Cache-Control` (the delivery check's „no max-age“ warning). It gets one week for `image/vnd.microsoft.icon` and `image/x-icon`, which is shorter than the other images because favicons keep a fixed URL.

### Migrating a project
- Add the two `ExpiresByType … icon` lines to `public/.htaccess` (see `bolt-htaccess/examples/public.htaccess`).
- Projects that copied `gdpr.twig` or `_cookie-table.twig` need no change; `canonical-classes.mjs --fix` already rewrote the widths.

## 1.6.3 — 2026-10-22

Fixes to the audit tooling, found by auditing a site behind a CDN with `bolt-audit`.

### Fixed
- `bolt-audit`: `audit.sh --base-url` never ran the asset delivery check. `verify.sh` reads only `BOLT_DELIVERY_URL`, which the audit did not set. The audit now sets it from the new `--delivery-url=`, or from `--base-url` when the `Server` header names Apache, Nginx or LiteSpeed (`symfony serve` and PHP's built-in server keep it off), and `profile.md` has an *Asset delivery check* row.
- `bolt-audit` and `verify-all.sh`: a pass line containing a warning word rated the skill `WARN` — `bolt-contenttypes` on „✓ no warning or danger notice“, `bolt-legal-cz` on „withdrawal notice“ in its manual checklist. Pass lines (`✓ …`, `PASSED: …`, `OK: …`) and zero counts („0 advisory warnings“) are ignored; `audit.sh` counts „Notice:“ lines, not every „notice“.
- `bolt-cookie-consent`, `bolt-legal-cz`, `bolt-disable-api`, `bolt-htaccess` `verify.sh`: the reachability probe gave the site 2 s, so a production site on a cold cache reported „not reachable“ and its live checks were skipped. The probe now waits 10 s; a closed port still fails at once.
- `bolt-htaccess` and `bolt-disable-api` `verify.sh`: their live `/index.php/…` probes caused the bug they look for. On a site without the Pitfall 10 rules, the request puts the hosting path into Bolt's cached canonical links and `llms.txt` for the cache lifetime (seen during an audit). The probes now run only when the project's `public/.htaccess` has the rules, and say why they were skipped. If the local file has the rules but the server's copy does not, the htaccess check says to upload it.
- `bolt-asset-caching` `check-delivery.php`: names the crawled pages that did not answer 200 (status or „no response“). Before, it only counted them, so a timeout or a 5xx hid part of the site without saying which part.
- `bolt-asset-caching` `verify.sh`: the live header check looked only for the project's `symfony serve` and skipped on staging / production. It now uses `BOLT_BASE_URL` when it answers, and reports a sample image the site does not have (HTTP 404) instead of „no cache-control“.

### Migrating a project
- Nothing changes in projects; the fixes are in the audit and verification scripts.
- **Before checking a live site after adding the Pitfall 10 rules:** upload `public/.htaccess` first. The checks now request `/index.php/…` whenever the local file has the rules, and on a server without them that request poisons Bolt's cached links for the `caching: canonical` lifetime.
- **Audits:** when `--base-url` is `symfony serve`, pass `--delivery-url=` with a staging or production URL to include the delivery check.

## 1.6.2 — 2026-10-22

Fixes found by auditing a site with `bolt-audit` and fixing the findings. They were checked on a local Apache with the project's `.htaccess` and in Bolt 6.1.9's own Twig environment.

### Fixed
- `bolt-htaccess`: `/index.php/<page>` answered 200 with the homepage. Symfony then took the hosting path as its base URL, and Bolt cached it into the canonical links, `/sitemap.xml` and `/llms.txt` (`https://example.cz/domains/example.cz/public/index.php/…`). Any visitor could trigger this. `examples/public.htaccess` now redirects `/…/index.php/page` to `/…/page` and `/domains/<host>[/public]/page` to `/page`, and answers 404 to any other path naming `index.php`. All three rules match `%{THE_REQUEST}`, so internal rewrites never trigger them. New Pitfall 10. `verify.sh` section 2 fails without the rules; section 6 expects `/index.php/bolt-htaccess-probe?x=1` → 301. Pitfall 9 no longer claims a site on the same host sits directly in `www/`.
- `bolt-legal-cz`: with `dic: ~` (the scaffold default) or any other `~` value, `_legal-identity.twig` made every page answer 500 (`Method Bolt\Collection\DeepCollection::dic does not exist`). The partial now converts `contact:` and `legal:` with `toArray()`, and `verify.sh` step 3 fails on a copy without it.
- `bolt-legal-cz`: ARES reports every public register as one source (VR). `check-site.php` and `check-legal.php` therefore treated a spolek, nadace, ústav, o.p.s. or SVJ as a Commercial Register company and asked for „Zapsáno v obchodním rejstříku“. The register is now derived from the section of the spisová značka (L = spolkový rejstřík, …), such operators are `other`, and the scripts print the sentence to use and compare `registry.text` with ARES. The scaffold's placeholder for `other` is an association example, not an attorney's.
- `bolt-cookie-consent`: in Bolt, `theme.yaml` blocks are collections. `|column('category')` found no consent categories in them, so `_consent-mode.twig` and `_cookie-banner.twig` rendered nothing. `gdpr.twig` threw on `summary: ~`. Every template now converts `privacy:` / `analytics:` with `toArray()`, and `verify.sh` step 3 fails on a copy without it.
- `bolt-menu` `verify.sh`: a backtick in the embedded PHP ran as a shell command (`locales:: command not found`).
- `bolt-disable-api` `verify.sh`: `/index.php/api/contents` may answer a redirect to `/api/contents`. A 200 with HTML (the homepage) is reported as the `bolt-htaccess` Pitfall 10 problem, not as an exposed API.

### Added
- `bolt-add-language`: `examples/_hreflang.twig`, `<link rel="alternate" hreflang>` for every locale plus `x-default`. Neither Bolt nor bolt-seo prints these. The `bolt-theme-init` master layout (and the `WORKFLOWS.md` skeleton) includes it in the `seo` block, so the 404 / 403 pages carry none. `verify.sh` section 7 checks the include and the locale list.
- `bolt-extension-setup` § 2.6: `robots.txt` names the sitemap. `verify.sh` warns without the line.
- `bolt-runtime-extensions` `verify.sh`: calls `locale_link()` and fails when `javascript:` / `data:` URLs pass or the query string and hash are lost.
- `bolt-helper-pages` `verify.sh`: catches contact details on the 503 page that come from the catalog units it uses or from `theme/contact/…`.
- `bolt-menu` `verify.sh`: warns when `js/src/menu.ts` has no Escape handling.
- `bolt-code-quality` `verify.sh`: warns on the deprecated `BracesFixer` / `NewWithBracesFixer` in `ecs.php`.
- `bolt-audit`: example-map row for `_hreflang.twig`; checklist points for the hosting path in canonical / sitemap / llms.txt, the 503 catalog texts and hreflang.
- `WORKFLOWS.md` Integration Contract: read whole `theme.yaml` blocks through `toArray()`.

### Migrating a project
- **`bolt-legal-cz` / `bolt-cookie-consent` in use:** copy the current `_legal-identity.twig`, `_consent-mode.twig`, `_cookie-banner.twig`, `_privacy-form-note.twig` and `gdpr.twig` from the skills' `examples/`. A copy without `toArray()` now fails `verify.sh`.
- **Apache sites:** add the three `%{THE_REQUEST}` rules from `examples/public.htaccess` right after `RewriteEngine On` in `public/.htaccess`, upload it, and purge `/llms.txt` in any CDN.
- **Multilingual sites:** copy `examples/_hreflang.twig` to `partials/`, set its `locales` list, and include it after `{{ seo.metatags() }}` in the master layout's `seo` block.

## 1.6.1 — 2026-10-22

The www and HTTPS redirects work on hosts that serve the domain from a webroot subfolder. On a host serving from `www/domains/example.cz/` (WEDOS), `https://www.example.cz/` redirected to `https://example.cz/domains/example.cz/` (404), and plain-HTTP links did the same.

### Fixed
- `bolt-htaccess` `examples/root.htaccess` and Step 1, including the variant for a document root on `public/`: the redirect targets use `/$1` instead of `%{REQUEST_URI}`. The host forwards the request into the subfolder with an internal rewrite, so `REQUEST_URI` carried the prefix. `$1` is relative to the `.htaccess` folder on every layout. New Pitfall 9.
- `verify.sh` section 1 fails on `%{REQUEST_URI}` in a redirect target of the root or `public/` `.htaccess`.
- With `BOLT_BASE_URL` set to a production `https://` address, `verify.sh` section 6 checks that `https://www.<host>/…?x=1` and `http://<host>/…?x=1` answer one `301` to `https://<host>/…?x=1`.

### Migrating a project
Replace the two redirect rules of the root `.htaccess` with the ones in `examples/root.htaccess` and upload it. Browsers cache the broken 301, so test in a private window.

## 1.6.0 — 2026-10-22

`.env` holds everything production needs, including the secret; `.env.local` is local development only. On an SFTP deployment the upload answered 500 until `.env.local` was uploaded too, and that file then ran production with debug on.

### Changed
- `bolt-security-hardening` Step 1: the committed `.env` carries every production value. That includes a fresh `APP_SECRET`, generated per project with a one-line command in the step, and passwords in `DATABASE_URL` / `MAILER_DSN`. An SFTP upload therefore runs on its own, with no server-side `.env.local`. The repository must stay private; rotate the secret when it is shared. `examples/env` was rewritten accordingly.
- `.env.local` only switches a developer machine to `APP_ENV=dev`, `APP_DEBUG=1` and any host (new `examples/env.local`). It is never uploaded, because on the server it switches production into dev mode. Step 7, the pitfalls and "What each step stops" follow the change.
- `check-config.php` (`verify.sh` section 1):
  - fails on an empty or placeholder `APP_SECRET` in `.env` (the upload would answer 500), and prints the command to generate one;
  - passes on a real secret;
  - warns on one shorter than 32 characters;
  - no longer fails on a committed secret or on a password in a connection string;
  - warns when `.env.local` overrides `APP_SECRET`, or sets `APP_DEBUG=1` without `APP_ENV=dev`.
- `WORKFLOWS.md` 1.5, 7.5, 8.3 and the troubleshooting row, the `bolt-build` setup notes and intake E11 / E13, and the `bolt-audit` checklist and example map follow the new convention.

### Migrating a project on the 1.5 convention
1. Copy `examples/env` over `.env` and keep the project's own values: domain, database, mailer.
2. Generate a fresh secret into `.env` with the Step 1 command.
3. Reduce the local `.env.local` to `examples/env.local`.
4. Upload `.env`, then delete the server's `.env.local` and `var/cache/prod/`.

## 1.5.1 — 2026-10-22

Compression is the host's job, not the `.htaccess`'s. The 1.5.0 finding was measured on a local Apache only. On the production hosts, every page, CSS and JS file is already gzip-compressed without any rule in `.htaccess`.

### Removed
- `bolt-htaccess` Step 7 and the `mod_deflate` block in `examples/public.htaccess`, along with both checks in `verify.sh` (back to 6 sections): the static check and the live `Content-Encoding` probe. Also removed: the compression lines in the `bolt-audit` checklist and in `WORKFLOWS.md` 2.1.

### Added
- `bolt-htaccess` Pitfall 8: "Pages are sent uncompressed" on a local Apache. Neither Bolt nor Symfony compresses responses, and the hosts do it at server level, so the only check is a `curl` for `Content-Encoding` against production after the first deployment.

## 1.5.0 — 2026-10-22

Compressed pages and a maintenance page that never touches the database. Both come from a site audit: 204 KB of uncompressed HTML, CSS and JS per page, and a 503 page that loaded its phone and e-mail from a settings record.

### Added
- `bolt-htaccess` Step 7: a `mod_deflate` block in `examples/public.htaccess` that compresses the text responses. That covers pages rendered by Symfony and the CSS, JS, SVG, XML and JSON files Apache serves; images, WOFF2 fonts and PDFs stay out. Brotli is left to the host, and the step includes an Nginx line. `verify.sh` gets a static check (section 6, now 7 sections) and a live `Content-Encoding` probe of the homepage and `css/index.css`.

### Changed
- `bolt-helper-pages` § 5: the zero-database rule now covers the 503 page, the standalone layout and the scene, as well as the 500 page. Maintenance mode is on while the database is migrated or restored, so `setcontent`, `menu_array()` and settings records are out.
- `bolt-helper-pages`: the 503 page shows no phone numbers, e-mail addresses, status code, times or durations, and does not call the outage planned. It can be on without anyone noticing, so it only says that the site is being worked on and offers *Zkusit znovu*. The examples and the § 7 template were updated, and `_helper_scene.twig` renders the `code` watermark only when one is passed.
- `bolt-helper-pages/scripts/verify.sh`: fails on `setcontent` / `menu_array()` in the 500 and 503 pages, the layout and the scene, and when the 503 page does not extend the standalone layout. It warns on `tel:` / `mailto:` on the 503 page. A `maintenance` entry with `/` (or a missing root entrypoint) now fails instead of warning. Section counters fixed (`[1/5]`…`[5/5]`).
- `bolt-audit` checklist (bolt-htaccess, bolt-helper-pages) and `WORKFLOWS.md` 2.1 / 6.4 follow both changes.

## 1.4.1 — 2026-10-22

Admin icons that render: ContentType icons only from the Font Awesome version Bolt bundles: FA 6 names show empty boxes in the sidebar.

### Added
- `bolt-contenttypes` rule 11: `icon_one` / `icon_many` must be Font Awesome Free **solid** icons of the version in `bolt/assets` (5.15.4 in Bolt 6.1). Bolt prints `fas fa-<name>`, so FA 6 / 7 names (`sliders`, `screwdriver-wrench`, `house`, `gear`, …), brand icons and style prefixes render as empty boxes. The rule includes a table of where each option renders.
- `bolt-contenttypes/references/fontawesome-5.15.4-solid.tsv`: the 1,002 solid icons, each with its FA 6 / 7 names and search terms, generated from Font Awesome's `metadata/icons.yml`.
- `bolt-contenttypes/scripts/admin-icons.php`: `check` (in `verify.sh`, now 4 sections) reads the version and icon classes from Bolt's admin CSS, fails on unknown, newer-version, brand and malformed icons, names the 5.15.4 replacement, and warns on ContentTypes without icons. `list <word>` finds renderable icons by name, newer name or meaning. `generate` builds the list for another Font Awesome version.
- `bolt-contenttypes/scripts/admin-icons-browser.js`: render check in the logged-in admin. It loads the dashboard and every listing, edit and new page, and reports every icon without a CSS rule. That covers the server-rendered headings and the JSON the Vue sidebar, toolbar and dashboard listing render from. It is part of `WORKFLOWS.md` 7.1 and the `bolt-build` Phase 7 row, and Checkpoint 5's gate names rule 11.

### Fixed
- `bolt-theme-init/examples/contenttypes_snippet.yaml`: `fa:boxes-stacked` (FA 6) → `fa:boxes`.

## 1.4.0 — 2026-10-22

Every photo gallery opens in the PhotoSwipe lightbox, and template classes use their canonical token form — both from building a site with the skills.

### Added
- `bolt-theme-templates/scripts/canonical-classes.mjs`: reports every template class that has a shorter canonical form — the IDE's "The class `rounded-[var(--radius-card)]` can be written as `rounded-card`" hint — using the theme's own design system (`tailwindcss canonicalize`, Tailwind CSS v4.3+). Unlike the IDE inspection it also sees classes inside Twig strings and interpolated attributes; `--fix` rewrites the templates. `verify.sh` runs it as step 8 (now 9 steps) and fails until the templates are canonical.
- Rules for canonical classes and tokens over arbitrary values (`bolt-theme-templates` section 5, `bolt-tailwind-theme` section 3, `WORKFLOWS.md` 6.1): IDE diagnostics while editing, the script before the gate; a value match is not a meaning match; a value repeated with the same meaning becomes a role-named token (`--tracking-label`, `--spacing-page`, `--text-page`, `--breakpoint-3xs`).
- `bolt-theme-init` `photoswipe.ts`: localised UI — the button titles and error message come from the first gallery's `data-pswp-close-title`, `-zoom-title`, `-arrow-prev-title`, `-arrow-next-title`, `-error-msg` (new `gallery.*` units in the `bolt-theme-templates` catalogs); up to 12 slides kept decoded.
- `bolt-tailwind-theme` 5.H: `.pswp__custom-caption` styles (the module registered the caption element, but no skill styled it).
- `bolt-theme-init/scripts/verify.sh`: fails when templates use `.photoswipe-gallery` without the `./photoswipe` import, the `photoswipe` npm dependency or the CSS `@import`.

### Changed
- Any photo gallery gets the PhotoSwipe lightbox, also when the design does not show one (a static design has no click state) — `WORKFLOWS.md` decision matrix and 6.1, `bolt-build` intake S6, `bolt-theme-init`, `bolt-theme-templates`.

## 1.3.0 — 2026-10-22

ContentType safety (reserved field names, explicit slugs, English configuration) with a config-notices gate before content, and fixes from a site audit.

### Added
- `bolt-build`: `scripts/config-notices.php` runs the checks of the admin dashboard's **Bolt Configuration Notices** box (bolt/configuration-notices-widget) from the command line. It must exit 0 before any content is entered — a new gate in `WORKFLOWS.md` (Checkpoint 5, step 7.1) and in the `bolt-build` phase table and pitfalls.
- `bolt-contenttypes` rule 8: reserved field names. Names that Twig resolves to a method of Bolt's `Content` entity (`icon`, `status`, `author`, `fields`, …) fail everywhere; names of `SetField` methods (`label`, `value`, `name`, `type`, …) fail inside sets, which the dashboard widget does not catch. The verification lists both and names a replacement.
- `bolt-contenttypes` rule 9: an explicit `slug:` on every ContentType. Without it Bolt slugifies `name`, so `homepage:` named "Úvod" becomes `uvod` and `setcontent 'homepage'` throws.
- `bolt-contenttypes/scripts/verify.sh`: third section runs `config-notices.php`.
- `bolt-contenttypes` rule 10: all configuration in English (ContentType keys, field names, select values, template paths); only names, labels and public URL slugs use the site language. A reserved name is replaced by a contextual English name (`icon_service`, `fact_label`), not a translation. The verification fails on non-ASCII identifiers.

### Fixed
- `bolt-theme-init`: the `collapse` mobile menu closes on Escape and returns focus to the menu button, as the drawer and the dropdowns already did (`examples/js/src/menu.ts`).
- `bolt-theme-templates/scripts/verify.sh` [7/8]: a utility must start a token, so ids and slugs such as `jak-to-funguje` are no longer reported as missing `to-*` gradient classes.

## 1.2.0 — 2026-10-19

New skill `bolt-legal-cz`, and fixes from a review of every skill against bolt/core 6.1.9 and four production sites.

### Added
- `bolt-legal-cz`: mandatory legal information for Czech business websites. Asks first who operates the site (OSVČ – živnostník, company, regulated profession, non-business), renders the § 435 OZ identity (name, seat, IČO, Trade / Commercial Register entry, DIČ) and the consumer information (ADR body, complaints, terms, the § 1830a withdrawal button from 1. 1. 2027, review verification) from `theme.yaml` in the footer of every page, and verifies the data against ARES and the live site. `scripts/check-site.php` checks any website without a Bolt project. Wired into `bolt-menu`'s footer, `WORKFLOWS.md` (Phase 0 decisions, step 6.6), the `bolt-build` intake (L1–L5), `verify-all.sh` and `bolt-audit`.

### Security
- `bolt-runtime-extensions`: `locale_link()` returns `#` for any scheme other than `http`, `https`, `mailto` and `tel`, so a `javascript:` link stored in an editable field never reaches an `href`.
- `bolt-htaccess`: `public/.htaccess` runs only `index.php`; any other `*.php` in `public/` answers 403. The verifier warns when the rule is missing.
- `bolt-helper-pages`: the 500 and 503 config entries name root entrypoints without `/`, because Bolt looks up `dir/template.twig` as a record (a database query) before rendering it. Documents the two core listeners that still break the branded 500 page when the database is down.
- `bolt-add-language`: the locale switcher collapses leading slashes (no off-site link from `//host` requests) and keeps the base path of sub-directory installs.
- `bolt-cookie-consent`: scripts held back as `type="text/plain"` keep their CSP nonce when activated.
- `bolt-security-hardening`: documents a nonce path for the strict CSP and the trade-off of `style` / `id` / `name` in the HTML cleaner.

### Fixed
- `bolt-runtime-extensions`: the download-size filter is now `format_file_size`. Bolt core already registers `format_bytes`, which won, so the skill's filter never ran. Sizes use decimal units (1 kB = 1000 B) and take a decimal separator.
- `bolt-runtime-extensions`: `locale_link('/')` returns `/en/` (Bolt's localized homepage route) instead of `/en`, which cost a redirect and left the menu's home item inactive.
- `bolt-extension-setup`: sitemap listing alternates use the listing route of each locale (they used the singular record slug); adds `x-default`; drops the deprecated `image:title`; llms.txt links go through `markdown_url`.
- `bolt-contenttypes`: rule 5 explains the real risk of non-localized text (the English tab overwrites the shared value) instead of a validation error that does not happen; `html` is Trumbowyg, not CKEditor.
- `bolt-timezone`: dates are stored as wall time without a zone, not UTC; adds the migration note for live sites.
- `bolt-tailwind-theme`: tokens use `@theme static inline`, so `--color-accent` and the other tokens always exist as CSS variables (helper pages read them); smooth scrolling respects reduced motion.
- `bolt-asset-caching`: one Nginx source for `/theme/`, `/files/` and `/thumbs/` (bolt-security-hardening); the static-file block no longer drops security headers with `add_header`.
- `bolt-menu`: the drawer is `role="dialog" aria-modal="true"`; dropdown ids are deterministic; CTA detection matches whole class names.
- `bolt-theme-templates`: `lead` is cleaned with `|sanitise`; pagination uses valid markup; `picture.twig` takes `sizes`; listing links come from the route instead of a hard-coded slug.
- `bolt-theme-init`: the example ContentType has `sanitise: true`; the scaffold rejects unsafe theme names.
- `bolt-code-quality`: `ecs.php` uses the successors of the deprecated `BracesFixer` and `NewWithBracesFixer` (identical output); CI pins the extension installer and checks Composer's installer signature; `make install` is marked dev-only.

### Changed
- Verifiers parse instead of grepping: `bolt-add-language` (`check-language.php`: app_locales, ContentTypes, catalog key parity, menu labels) and `bolt-contenttypes` (`check-contenttypes.php`).
- `bolt-code-quality` fails on ECS and PHPStan errors (they were notices).
- `bolt-disable-api` refuses `404` on data endpoints (only switched-off features may 404).
- `bolt-tailwind-theme` builds into a temporary file and `bolt-timezone` boots the kernel with temporary cache folders: audits no longer write into the theme or `var/cache/prod`.
- `bolt-extension-setup` checks installed packages, not `composer.json`.
- Repository CI (`.github/workflows/ci.yml`): `composer validate`, `php -l`, `bash -n`, ShellCheck and YAML parsing of the examples.

## 1.1.3 — 2026-10-10

See the git history for 1.0.0 – 1.1.3.
