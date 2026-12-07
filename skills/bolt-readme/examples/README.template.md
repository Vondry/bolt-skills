<!--
  bolt-readme template. Replace every <…>, delete what does not apply, keep the headings in this order.
  Facts come from `php vendor/tomvondracek/bolt-skills/skills/bolt-readme/scripts/facts.php` and the project's AGENTS.md —
  never from memory. No secrets: say where a password or key lives, never its value.
-->
# <Site name>

<One or two sentences: what the site is, whose it is and what it does for them — e.g. "Website of FM autoservis,
a car service in Velké Meziříčí: services, prices, contact and the operator's legal pages.">

- **Live:** https://<domain> <(also www, temporary host …)>
- **Admin:** https://<domain>/bolt <(or the moved admin path)>
- **Operator:** <client / legal entity, IČO> — <contact person or e-mail for content questions>
- **Repository:** <git remote> (private)

## At a glance

| | |
| :--- | :--- |
| Stack | Bolt CMS <6.x.y> on Symfony <6.4>, PHP <8.5> |
| Languages | <cs (default), en> |
| Database | SQLite `var/data/bolt.sqlite` <(+ others)> |
| Theme | `public/theme/<theme>` — Tailwind CSS v4 + TypeScript (Rollup) |
| Hosting | <Apache shared hosting at …, document root = project root> |
| Deployment | <SFTP upload, see Deployment> |
| E-mail | <SMTP provider / sender, or "none"> |
| Analytics / tracking | <bolt-request-analytics (cookieless) / GA4 behind consent / none> |
| Built with | [bolt-skills](https://github.com/Vondry/bolt-skills) <1.x> — site plan and decisions in [AGENTS.md](AGENTS.md) |

## Content model

What editors manage in the admin. <A sentence on the overall idea: "every page is a singleton", "contact data lives in …".>

| ContentType | URL | Holds |
| :--- | :--- | :--- |
| `<key>` (<admin name>) | <url or "— (viewless)"> | <what it is for, who edits it, what reads it> |

<Rules editors must know: required image sizes, what a field drives on the site, what must match what.>

## Pages and URLs

- <menu pages, record pages, static pages (`/zasady-ochrany-osobnich-udaju`), search, sitemap.xml, llms.txt>
- Redirects: <old URL → new URL, and why>

## Custom code

<Only what the project adds to Bolt — src/ by area, console commands, routes, extensions it depends on.
"None beyond the bolt-skills standard extensions" is a valid answer.>

| Where | What |
| :--- | :--- |
| `src/<Area>/` | <purpose> |

## Local development

Requirements: PHP <8.5> with <pdo_sqlite, intl, gd, …>, Composer, Node <22+>, Symfony CLI.

```bash
composer install
cp <…> .env.local            # APP_ENV=dev — see bolt-security-hardening examples/env.local
<get the database: copy var/data/*.sqlite from the server / a backup — the repository has no content>
cd public/theme/<theme> && npm install && npm run dev && cd -
make start                   # https://127.0.0.1:8000, admin at /bolt
```

<Anything unusual: a second database, a QA copy, a required API key for local work.>

## Theme

- `npm run dev` (watch) / `npm run prod` (build) in `public/theme/<theme>`; bump `assets_version` in `theme.yaml` after a
  production build.
- <Where the design tokens live, the main components, the design source (Figma file, design folder).>

## Quality and tests

```bash
make cscheck      # ECS + PHPStan level max
make test         # unit + integration tests
make smoke        # every page in production mode on copies of var/data
```

CI: <GitLab — jobs>. <Coverage target, performance budgets, anything special.>

## Deployment

<Step by step, as it is really done — build, upload, what never to upload, cache, migrations, checks afterwards.>

1. `make install_prod`, `npm run prod` in the theme, bump `assets_version`.
2. Upload <…>; never upload `.env.local`, `var/` (except the first database upload), `public/files/`, `node_modules/`, `tests/`.
3. Delete `var/cache/prod/` on the server.
4. `SMOKE_BASE_URL=https://<domain> make smoke`.

## Operations

- **Secrets:** production values (incl. `APP_SECRET`, `MAILER_DSN`) are in `.env` <(committed / kept outside git — where)>.
- **Data:** <which files hold live data, that they are never overwritten by an upload, how to back them up>.
- **Cron:** <commands and schedule, or "none">.
- **Accounts:** <who has admin access, which roles exist — no passwords>.
- <Known limits, open issues worth knowing: link AGENTS.md → Open issues.>

## Further reading

- [AGENTS.md](AGENTS.md) — site plan, decisions in force, open issues, handover (for people and coding agents).
- <docs/…>
- History: `git log`.
