---
name: bolt-readme
description: >-
  Use this skill when a Bolt CMS 6 site is built and done (the last step of bolt-build / WORKFLOWS Phase 8), when
  taking over a project whose README.md is still Bolt's stock "Bolt 5 standard project skeleton", or whenever a change
  makes the README wrong (a new ContentType, host, deployment step or command). Replaces the stock README with one
  about this project — what the site is and for whom, live and admin URLs, operator, stack and versions, content
  model, pages and redirects, custom code, local setup, theme build, tests, deployment, operations (where secrets and
  live data are, cron) and pointers to AGENTS.md — written from facts read out of the project (scripts/facts.php),
  never from memory, with no secret values. verify.sh fails on stock text, missing sections, drift between the
  README and the code, and secrets.
---

# Project README (`bolt-readme`)

Every project starts from `bolt/project`, whose `README.md` explains how to install Bolt 5 with Docker — nothing about
the site. The repositories are private, so the README can say everything a developer (or an agent) taking over needs:
what the site is, where it runs, how its content is modelled, how to run, test and deploy it, and where its data and
secrets live.

**README.md vs. AGENTS.md.** `AGENTS.md` (bolt-build) holds the site plan, the decisions in force, open issues and the
handover — the reasoning. `README.md` is the overview and the how-to: it states facts and links to `AGENTS.md` for the
why. Neither repeats the other; neither is a change log (`git log` is).

**When.** The last step of a build — WORKFLOWS 8.6, after everything else passes — and again whenever a change makes it
wrong: the verification fails when ContentTypes, the theme folder, `make` targets or linked files no longer match.

---

## Step 1: Collect the facts

```bash
php vendor/tomvondracek/bolt-skills/skills/bolt-readme/scripts/facts.php > /tmp/facts.md
```

Read out of the project, never guessed:

| Area | Source |
| :--- | :--- |
| Site name, domains, canonical, git remote | `config/bolt/config.yaml`, `.env` (`SYMFONY_TRUSTED_HOSTS`, `BOLT_CANONICAL`), `git remote` |
| Stack | `composer.lock` (bolt/core, Symfony, extensions), `composer.json` (PHP), `config/services.yaml` (locales), databases from `.env` (SQLite paths; other DSNs without credentials) |
| Content model | `contenttypes.yaml` (key, name, URL, singleton / listing / viewless, field count) and record counts from the database |
| Navigation and URLs | `menu.yaml`; routes the project adds (App\ controllers, static pages, redirects) and `app:*` console commands from `bin/console` |
| Code | `src/` by folder (the bolt-skills standard classes marked) |
| Theme | `theme.yaml` (`assets_version`, contact), `package.json` scripts and libraries |
| Quality | `make` targets with their descriptions, composer scripts, GitLab CI jobs, test folders, smoke pages |
| Hosting | root / public `.htaccess`, Docker files, `var/data` files |
| Documentation | `AGENTS.md` sections, `docs/`, bolt-skills version |

Then read `AGENTS.md` (site plan, decisions, deployment checklist, handover) for what the code cannot say: who the
operator is, how the site is deployed, what editors must know, what is unusual.

## Step 2: Write README.md

Replace the whole file with [`examples/README.template.md`](examples/README.template.md), filled in. Keep its headings
and their order — the verification looks for them:

1. `# <Site name>` and two sentences: what the site is, whose, what it does for them. Then live URL(s), admin URL,
   operator (name, IČO), repository.
2. `## At a glance` — one table: stack and versions, languages, databases, theme, hosting, deployment, e-mail,
   analytics, bolt-skills version.
3. `## Content model` — every ContentType: key in backticks with its admin name in parentheses
   (`` `services_page` (Služby) ``), URL, what it holds and what reads it. Then what editors must know.
4. `## Pages and URLs` — menu pages, record pages, static pages, search, sitemap, llms.txt; redirects with their reason.
5. `## Custom code` — what the project adds to Bolt (`src/` by area, commands, routes, extensions). One line when it is
   only the bolt-skills standard classes.
6. `## Local development` — requirements and the exact commands; **how to get a database** (the repository has no
   content: copy `var/data` from the server or a backup; never fixtures).
7. `## Theme` — build commands, `assets_version`, where tokens and components live, the design source.
8. `## Quality and tests` — `make cscheck`, `make test`, `make smoke`, CI jobs.
9. `## Deployment` — the real procedure, numbered: build, what to upload and never upload, cache, migrations, the smoke
   run against production.
10. `## Operations` — where the secrets are (file, not values), which files hold live data and that uploads never
    overwrite them, backups, cron, accounts and roles (no passwords), known limits.
11. `## Further reading` — `AGENTS.md`, `docs/`, `git log`.

Rules:

- **Facts only, and current.** Every number, version, URL and name comes from Step 1 or `AGENTS.md`. No plans, no
  history ("we first tried …"), no generic Bolt documentation.
- **No secrets.** Never a password, `APP_SECRET`, API key, the password part of a DSN, an admin's password. Say where it
  is (`.env` on the server, the password manager entry). Usernames of shared admin accounts are fine; personal
  credentials are not.
- **The repository is private, the README is still a document.** Operator details that are public anyway (company
  name, IČO, address) are fine; private phone numbers of individuals only when the operator publishes them on the site.
- **Language:** English, like `AGENTS.md`; names, labels and URLs as they are on the site (Czech).
- **Short enough to read**: an overview with links. Long procedures go to `docs/`, reasoning to `AGENTS.md`.
- **Leave out empty sections** only when one line says why ("No custom code beyond the bolt-skills standard
  extensions.") — the recommended sections are expected.

## Step 3: Verify

```bash
bash vendor/tomvondracek/bolt-skills/skills/bolt-readme/scripts/verify.sh
```

1. **This project, not the skeleton**: fails on text of the stock `bolt/project` README and on template placeholders
   left (`<domain>`, `<Site name>` …); needs a `# Title`.
2. **Sections**: fails without `## At a glance`, `## Content model`, `## Local development`, `## Deployment`; warns
   when a recommended section is missing.
3. **Facts still true**: fails when the theme folder or a ContentType key is not named, when the content model lists a
   ContentType that no longer exists, when a `make` target named does not exist, when a relative link points at no file;
   warns when the Bolt version differs from `composer.lock` or the production domain is not named.
4. **No secrets**: fails when the value of any `*SECRET*`, `*PASSWORD*`, `*KEY*`, `*TOKEN*` variable of `.env` /
   `.env.local` (or the password of a DSN) appears, or a URL with credentials or a private key; warns above 40 KB.
   Searched in code blocks too.

## Step 4: Keep it current

A change that makes the README wrong updates it in the same commit: a ContentType added, renamed or removed; a new
host, domain or deployment step; a new `make` target or console command the operator runs; a new cron job. The
verification (also in `verify-all.sh` and `bolt-audit`) catches the drift it can see.

## Pitfalls

| Symptom | Cause | Fix |
| :--- | :--- | :--- |
| `secrets in the README: MAILER_DSN` | the DSN was pasted as an example | write `MAILER_DSN` (SMTP of <provider>) is set in `.env` — no value |
| `ContentTypes not in the README` after a release | a ContentType was added | describe it in the content model in the same commit |
| `make targets that do not exist` | a target was renamed in the Makefile | update the command in the README |
| The README repeats AGENTS.md | decisions copied in | keep the fact in the README, the reasoning in AGENTS.md, link it |
