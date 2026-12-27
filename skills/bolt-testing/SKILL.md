---
name: bolt-testing
description: >-
  Use this skill whenever setting up, extending or running automated tests in a Bolt CMS 6 project:
  PHPUnit with the shared configuration (strict failOn*, unit and integration suites, .env.test for a
  production .env), the kernel and service-wiring tests every project carries, and a production smoke
  test that starts the real site in production mode (APP_ENV=prod, debug off, the production cache,
  copies of the SQLite databases) and opens every page of a short list and of the sitemap over HTTP —
  status, <title>, <h1>, expected texts, redirects, the 404 page, no error or debug output, the homepage's
  links and built assets — or the same checks against a running site (SMOKE_BASE_URL) after an upload. Includes the
  Makefile / composer / GitLab CI wiring, a page-list generator and verification.
---

# Bolt CMS Tests (`bolt-testing`)

Three layers, from fast to real:

| Suite | What it runs | Needs | Command |
| :--- | :--- | :--- | :--- |
| `unit` | each class of `src/` alone, with test doubles | nothing | `composer test` / `make test` |
| `integration` | the booted test kernel: the classes wired as the site uses them (`KernelTest`, `ServiceWiringTest`, the project's own) | nothing (APP_ENV=test) | `composer test` / `make test` |
| `smoke` | **the site in production mode over HTTP**: every page of `smoke-pages.yaml` and of the sitemap | the project's SQLite databases in `var/data`, or a running site | `make smoke` / `SMOKE_BASE_URL=https://… make smoke` |

The first two run in CI on every push. The smoke test catches what the test kernel cannot: a page that fails only with the production container or cache (a service missing outside `dev`, a Twig error hidden by a dev fallback), debug output or `[DOPLNIT]` left on a page, a template that breaks on the real content, a theme asset the production build did not produce. It runs before an upload (locally, on copies of the real databases) and after it (against the live site).

Functional tests of the project's own code (controllers, forms, admin screens) belong in `integration`; [`references/functional-tests.md`](references/functional-tests.md) lists what Bolt needs to run requests in the test kernel.

---

## Step 1: PHPUnit and the shared configuration

```bash
composer require --dev phpunit/phpunit phpstan/phpstan-phpunit
bash vendor/tomvondracek/bolt-skills/skills/bolt-testing/scripts/scaffold.sh
```

`scaffold.sh` copies, keeping files that exist (`--update` refreshes the files that must stay identical to the skill's):

| File | Purpose |
| :--- | :--- |
| `phpunit.dist.xml` | `failOnDeprecation` / `failOnNotice` / `failOnWarning`, suites `unit`, `integration`, `smoke`, `defaultTestSuite="unit,integration"`, coverage source `src/` |
| `.env.test` (`examples/env.test`) | `KERNEL_CLASS`, a test `APP_SECRET`, `APP_DEBUG=1` — the committed `.env` holds production values with debug off (`bolt-security-hardening` Step 1), and without debug the test container is not rebuilt after a change |
| `tests/bootstrap.php` | loads `.env` through Symfony's Dotenv, as the console does |
| `tests/Integration/KernelTest.php` | the kernel boots and sets PHP's timezone to Bolt's (`bolt-timezone`) |
| `tests/Integration/ServiceWiringTest.php` | every class in `src/*.php` is wired: Twig extensions registered and owning their names, form type extensions applied, subscribers listening with their priorities |
| `tests/Smoke/*` | the production smoke test (Step 2) |

Rules for the suites:

- **CI needs no secret and no database.** Every non-secret value the tests read goes into `.env.test` (trusted hosts, `LOCK_DSN`, a test `ALTCHA_HMAC_KEY` …); a test that needs a database uses SQLite in memory (`DATABASE_URL='sqlite:///:memory:'` in `.env.test`) and creates the schema it needs. A test never opens `var/data`.
- **Turn off the translator's auto-add** before writing request tests (`bolt-theme-templates` section 4): with it on, every request a test makes writes the strings it could not translate into `translations/`.
- **Static analysis covers `tests/`**: `scaffold.sh` adds `tests` to the `paths` of `phpstan.dist.neon` (`bolt-code-quality`; its `ecs.php` finds the folder by itself). The composer script names no path — one on the command line would replace that list. `verify.sh` warns when the tests are not analysed.

## Step 2: The production smoke test

`tests/Smoke/ProductionSmokeTest.php` (group of its own: the `smoke` suite) asks `ProductionServer` for the site:

- **`SMOKE_BASE_URL` set** — the running site at that URL (staging, or production after an upload). Nothing is started.
- **Otherwise** — PHP's built-in server runs the project as production would:
  - `APP_ENV=prod`, `APP_DEBUG=0`, and **every value of `.env` (and `.env.prod`) passed as a real environment variable**, so the machine's `.env.local` (dev mode, local mailer) cannot override them;
  - every `.env` variable that points at `sqlite:///%kernel.project_dir%/var/data/<file>` gets a **copy** of that file (with its `-wal`) in a temporary folder — page views, timed publishing, sessions in the database never touch the real data;
  - **any other database stops it**: with a MySQL or PostgreSQL URL (or a SQLite file outside `var/data`) in `.env`, the local server is not started and the tests are skipped with the reason. `.env` holds the production values (`bolt-security-hardening` Step 1), so the server would open the live database. Such a site is tested with `SMOKE_BASE_URL`;
  - its own cache and log folders (`APP_CACHE_DIR`, `APP_LOG_DIR`): `bin/console cache:warmup` builds a fresh production cache there first, so a stale `var/cache/prod` cannot hide or cause a failure;
  - `MAILER_DSN=null://null`; trusted hosts and proxies lifted (the pages are requested as `127.0.0.1`);
  - `tests/Smoke/router.php` copies the environment into `$_SERVER` (the built-in server keeps it out, and Dotenv would then load `.env.local`).
  
  The temporary folder is deleted at the end of the run. Not redirected: settings that name a file in `config/` instead of an environment variable — the request analytics database records the smoke requests as a bot (its User-Agent says so) — and `var/sessions`.
- **No database that can be copied and no URL** (CI, a MySQL site) — the tests are skipped with the reason.

The checks:

| Test | Fails when |
| :--- | :--- |
| `testRunsInProductionMode` | `/` does not answer 200, or carries `X-Debug-Token` / the web debug toolbar (debug on in "production") |
| `testPage` (one case per entry of `smoke-pages.yaml`) | the status differs; the `<title>` / first `<h1>` does not contain the expected text; a `contains:` text is missing; a redirect points elsewhere; or — on every HTML page — there is no `<title>`, no `<html lang>`, or the body has error or debug output (`Stack trace:`, `Fatal error`, PHP warnings, Twig's exception text, the toolbar, a `[DOPLNIT]` placeholder) |
| `testSitemapPages` | a page of `/sitemap.xml` (following a sitemap index; only paths, never another host; at most `sitemap_limit`) does not answer 200 or fails the HTML checks above. All problems are listed together |
| `testHomepageLinksWork` | a link of the homepage to the site itself (menus, footer, buttons, lightbox images — not `/bolt`) does not answer 2xx or a redirect: a menu item pointing at a page that no longer exists |
| `testHomepageAssetsExist` | a stylesheet, script, preloaded file or icon the homepage links from the site does not answer 200 with content (theme not built, `assets_version` pointing at nothing) |

## Step 3: The page list (`tests/Smoke/smoke-pages.yaml`)

```yaml
pages:
  - { path: /, title: 'Example', h1: 'Example' }
  - { path: /kontakt, title: 'Kontakt', h1: 'Kontakt', contains: [ 'info@example.cz' ] }
  - { path: /sluzby/montaz, title: 'Montáž' }
  - { path: /search?searchTerm=montaz, title: 'Hledání: montaz' }
  - { path: /akce, status: 302 }
  - { path: /o-firme, redirect: /o-nas }              # an old URL: 301 to this path
  - { path: /stranka-ktera-neexistuje, status: 404, title: '404' }
sitemap_limit: 200
```

| Key | Meaning |
| :--- | :--- |
| `path` | the page, with a query string if needed (required, starts with `/`) |
| `status` | the expected HTTP status (default 200; 301 when `redirect` is given) |
| `title` / `h1` | text the `<title>` / first `<h1>` contains |
| `contains` | texts the page must show (a phone number, an e-mail address) |
| `redirect` | the path and query a 301 (or the given 3xx) points to |

An unknown key fails the run (a typo is never silently ignored). What to list:

- the homepage and every page of the main menu, each with its title and heading;
- one record page per routable ContentType, the search page with a term, the 404 page;
- redirects that must keep working (URLs of an old site);
- texts that must never disappear (contact details, the operator's legal identity) as `contains`.

Keep the texts short and stable — what the page **is**, not what an editor rephrases tomorrow (no news titles, no dates, nothing that changes with the season on a site whose homepage does). Every other page is covered by the sitemap pass anyway.

To start the list from the current site:

```bash
php vendor/tomvondracek/bolt-skills/skills/bolt-testing/scripts/suggest-pages.php 30 > /tmp/pages.yaml
```

It prints the sitemap's pages with their current `<title>` and `<h1>` from the same production server. Review it before saving — a suggestion copied from the page only proves the page did not change; keep what defines the page, drop what editors change.

## Step 4: Commands and CI

`composer.json` (`examples/composer_scripts.json`):

```json
"scripts": {
    "test": "@php vendor/bin/phpunit",
    "smoke": "@php vendor/bin/phpunit --testsuite smoke"
}
```

`Makefile` (`examples/Makefile_snippet`): `make test`, `make smoke`. Usage:

```bash
make test                                         # unit + integration, every change
make smoke                                        # before an upload: the site in production mode
SMOKE_BASE_URL=https://www.example.cz make smoke  # after an upload: the live site
```

GitLab CI (`examples/gitlab-ci_snippet.yml`, on top of `bolt-code-quality`'s pipeline): `phpunit` runs the default suites on every push with a JUnit report; `smoke:production` is a manual job with `SMOKE_BASE_URL` set to the live site, started from the pipeline page after an upload. The CI has no copy of the databases, so it never starts the local production server.

## Step 5: Verification

```bash
bash vendor/tomvondracek/bolt-skills/skills/bolt-testing/scripts/verify.sh            # checks + runs the smoke test
bash vendor/tomvondracek/bolt-skills/skills/bolt-testing/scripts/verify.sh --no-run   # checks only
```

1. **PHPUnit**: in `require-dev`, `phpunit.dist.xml` with the three `failOn*`, a `smoke` suite on `tests/Smoke`, a `defaultTestSuite` without it, no suite running all of `tests/` without excluding `tests/Smoke`; `.env.test` with `KERNEL_CLASS` and `APP_DEBUG=1`; `tests/bootstrap.php`.
2. **Kernel and wiring tests** present and identical to the skill's (warning).
3. **Smoke test files** present; the PHP files identical to the skill's (warning — `scaffold.sh --update`); `smoke-pages.yaml` parses, `/` has a title that is not the example's, a 404 entry exists (warning), at least three pages with expectations (warning).
4. **Commands**: composer `test` / `smoke`, make `test` / `smoke`, a CI job running PHPUnit (warnings).
5. **The smoke test itself** on the local production server, or on `SMOKE_BASE_URL`. `BOLT_BASE_URL` is ignored: it points at the dev server, and the test checks production mode.

## Pitfalls

| Symptom | Cause | Fix |
| :--- | :--- | :--- |
| `testRunsInProductionMode` fails with `X-Debug-Token` | `SMOKE_BASE_URL` points at the dev server, or the server's `.env` / `.env.local` sets `APP_ENV=dev` | Test production mode: no `.env.local` on the server (`bolt-security-hardening` Step 7) |
| Every smoke test is skipped | no `var/data/*.sqlite` (CI, fresh clone), or `.env` names a database server — the message says which | run locally, or set `SMOKE_BASE_URL` |
| `Production cache warmup failed` | the production container does not build — a service only configured for `dev`, a missing env variable | read the message; the same error would stop the uploaded site |
| A page passes locally, fails after the upload | the server's `.env`, PHP version or files differ | the smoke run against `SMOKE_BASE_URL` is the check that matters after an upload |
| `[DOPLNIT]` fails a page | an operator fact is still a placeholder | fill it in (handover), or keep the page out of the list until it is |
| The homepage title changes with the season | the expectation names the season's text | expect what stays: the site name in the title |
| New units appear in `translations/` after tests | the translator's auto-add is on | `bolt-theme-templates` section 4 |
