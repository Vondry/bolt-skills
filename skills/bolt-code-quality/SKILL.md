---
name: bolt-code-quality
description: >-
  Use this skill whenever setting up, standardizing, or verifying PHP code quality,
  static analysis, and CI/CD pipelines in a Bolt CMS repository. Configures
  Easy Coding Standard (ECS) with PSR-12/cleanCode rules, PHPStan level max static
  analysis on src/, unified Makefile commands (cscheck, csfix, stancheck, csclear),
  safe Doctrine migration synchronization, and a GitLab CI pipeline on PHP 8.5.
---

# Bolt CMS Code Quality, Static Analysis & CI Pipeline

Maintaining strict code standards and static analysis is essential for stable Bolt CMS applications. Across production Bolt CMS repositories, code quality is standardized into a four-pillar pipeline:

1. **Easy Coding Standard (ECS)** via `ecs.php`: Enforces PSR-12, clean code, `declare(strict_types=1)`, import ordering, and custom fixer rules.
2. **PHPStan level max** via `phpstan.dist.neon`: The strictest type checking on `src/` (and `tests/`, once `bolt-testing` has added them) with Symfony and Doctrine extension support.
3. **Task Automation** via `Makefile`: Standard developer targets (`cscheck`, `csfix`, `stancheck`, `csclear`), development database workflows (`db-update`, `db-reset`) and the production migration target (`db-migrate`).
4. **Automated CI/CD** via `.gitlab-ci.yml`: PHPStan on PHP 8.5 and every newer release added to the matrix (ECS once, on 8.5 — the PHP version the project requires), pinned and signature-checked tool downloads, Composer caching, Twig, XLIFF, and YAML syntax validation, and `composer audit` / `npm audit` for known vulnerabilities (`make audit` locally).

---

## Architectural Context

```text
Project Root (/)
├── composer.json               # Dev dependencies, scripts (lint, lint:fix, phpstan), allow-plugins
├── ecs.php                     # Easy Coding Standard rule definitions & fixer configuration
├── phpstan.dist.neon           # PHPStan configuration (level max on src/)
├── Makefile                    # Developer workflow targets (cscheck, csfix, db-update)
├── .gitlab-ci.yml              # CI pipeline (ECS, PHPStan, lint:twig, lint:xliff, lint:yaml)
├── var/cache/ecs/              # Cache directory for ECS runs (git-ignored, cleared by csclear)
└── var/cache/phpstan/          # Result cache of PHPStan (git-ignored)
```

---

## Step-by-Step Implementation

### Step 1: Install Composer Dependencies

Add the required testing and static analysis dependencies to `composer.json`:

```bash
composer require --dev \
  symplify/easy-coding-standard:^13.3 \
  phpstan/phpstan:^2.2 \
  phpstan/extension-installer:^1.4.3 \
  phpstan/phpstan-symfony:^2.0 \
  phpstan/phpstan-doctrine:^2.0 \
  phpstan/phpstan-deprecation-rules:^2.0
```

Enable the extension installer plugin, add the scripts and let `composer audit` report abandoned packages instead of failing on them:

```json
{
  "scripts": {
    "lint": "@php vendor/bin/ecs check --no-progress-bar --no-interaction",
    "lint:fix": "@php vendor/bin/ecs check --no-progress-bar --no-interaction --fix",
    "phpstan": "@php vendor/bin/phpstan --memory-limit=1G analyse -c phpstan.dist.neon"
  },
  "config": {
    "allow-plugins": {
      "phpstan/extension-installer": true
    },
    "audit": {
      "abandoned": "report"
    }
  }
}
```

*Note: With `phpstan/extension-installer: true`, Symfony and Doctrine extension rules are loaded automatically by PHPStan.*

*Note: `audit.abandoned: report` (or `composer config audit.abandoned report`) is required for `make audit` and the `composer-audit` CI job. Composer's default for `audit.abandoned` is `fail`, so `composer audit` exits 1 for an abandoned package even when there is no security advisory, and bolt/core 6 requires the abandoned `composer/package-versions-deprecated`, so without it the audit fails on every Bolt 6 project. Security advisories still fail the audit.*

---

### Step 2: Configure Easy Coding Standard (`ecs.php`)

Create `ecs.php` at the project root. This standard configuration is shared identically across all production projects:

→ [`examples/ecs.php`](examples/ecs.php)

* **Same settings as Bolt core, without its deprecated fixers.** Bolt's own `ecs.php` still uses `BracesFixer` and `NewWithBracesFixer`, which PHP-CS-Fixer 3 marks deprecated. This config uses their successors (`BracesPositionFixer`, `ControlStructureBracesFixer`, `ControlStructureContinuationPositionFixer`, `StatementIndentationFixer`, `SingleSpaceAroundConstructFixer`, `DeclareParenthesesFixer`, `NewWithParenthesesFixer`); on a test file with mixed brace styles both configs produce identical output.
* **`MbStrFunctionsFixer` is a risky fixer:** `csfix` rewrites `strlen()` to `mb_strlen()`, `substr()` to `mb_substr()` and so on. Right for text, wrong for byte counts (file sizes, binary data, `Content-Length`). Review its changes in the diff; for a file that must count bytes, skip the fixer for that path: `->withSkip([MbStrFunctionsFixer::class => [__DIR__ . '/src/SomeByteCounter.php']])`.

---

### Step 3: Configure PHPStan (`phpstan.dist.neon`)

Create `phpstan.dist.neon` at the root:

```neon
parameters:
    level: max

    paths:
        - src          # and `tests`, added by bolt-testing's scaffold

    treatPhpDocTypesAsCertain: false
    reportUnmatchedIgnoredErrors: true
```

* **`level: max`**: Everything level 8 enforces (strict typing, no undefined properties, explicit return and parameter types, nullability), plus no unchecked `mixed`: a value PHPStan can't type, such as a Bolt config value, `Content::getFieldValue()`, decoded JSON or a Doctrine query result, must be narrowed before it is used (see Pitfall 4). Projects still on `level: 8` get a warning from `verify.sh`.
* **`paths`** is the only place that says what is analysed. The composer script, `make stancheck` and CI pass no path: one given on the command line replaces the list, and `tests/` would silently drop out.
* **`treatPhpDocTypesAsCertain: false`**: Crucial in Symfony/Bolt environments where runtime doctrine entities or database hydrations may return values different from docblocks.

---

### Step 4: Configure `Makefile` Automation

Create or update the project's `Makefile`:

→ [`examples/Makefile`](examples/Makefile)

> [!IMPORTANT]
> **Why `sync-metadata-storage` and `version --add --all` matter in Bolt (development):**
> Bolt CMS manages core tables via Doctrine Schema, while project customizations may use Doctrine Migrations. After `schema:update` / `schema:create` has built the tables from the mapping, the migrations are synced and marked as applied so Doctrine does not try to run them again on top of the freshly created schema.

> [!CAUTION]
> **`db-update` and `db-reset` are development tools.**
> - `doctrine:schema:update --complete` drops tables that Doctrine does not map (tables created by other tools or extensions without entities).
> - `doctrine:migrations:version --add --all` marks every migration as executed **without running it**, so data migrations shipped by Bolt core or extensions are silently skipped.
> - `db-reset` drops the whole database.
> - Neither target (nor `make install`) loads Bolt's fixtures: the database stays empty of sample content. Create the first account with `bin/console bolt:add-user --admin`.
>
> On staging and production run the migrations instead — `make db-migrate`, i.e. `bin/console doctrine:migrations:migrate`, which is what Bolt itself asks for after `composer install` / `composer update` when migrations are pending.

---

### Step 5: Configure GitLab CI (`.gitlab-ci.yml`)

Create or update `.gitlab-ci.yml` at the root (the `phpunit` job and the manual production smoke job come from `bolt-testing`, `examples/gitlab-ci_snippet.yml`). The matrix starts at the PHP version the project requires: `"php": "^8.5"` in `composer.json`, `ARG PHP_VERSION=8.5` in the `Dockerfile`. A lock file resolved on 8.5 can hold packages that need 8.5, so jobs on an older PHP fail at `composer install`. When a newer PHP is released, add it to the `phpstan` matrix.

→ [`examples/gitlab-ci.yml`](examples/gitlab-ci.yml)

---

## Verification & Testing

### 1. Automated Verification Script
Run the built-in verification script to validate all files, configurations, and scripts:

```bash
skills/bolt-code-quality/scripts/verify.sh
```

The script verifies:
1. `ecs.php` existence, PHP syntax validity, and paths configuration; warns on the deprecated `BracesFixer` / `NewWithBracesFixer` (older copies of the example — take the current `examples/ecs.php`).
2. `phpstan.dist.neon` existence, `level: max` verification (`level: 8` is a warning), and paths configuration.
3. `composer.json` scripts (`lint`, `lint:fix`, `phpstan`) and dev dependencies; fails when the Makefile or `.gitlab-ci.yml` runs `composer audit` but `config.audit.abandoned` is not `report` / `ignore`.
4. `Makefile` targets (`cscheck`, `csfix`, `stancheck`, `csclear`, `db-update`; `db-migrate` recommended for production).
5. `.gitlab-ci.yml` lint stage and validation jobs (ECS, PHPStan, Twig, XLIFF, YAML).
6. Executes dry-run linting and static analysis on the configured paths if binaries are installed; warns when the composer script names paths itself.

### 2. Manual Commands
Run standard checks from the command line:

```bash
# Check code style without modifying files
make cscheck

# Automatically fix coding style violations
make csfix

# Run PHPStan static analysis alone
make stancheck
```

---

## Common Pitfalls & Solutions

### Pitfall 1: Corrupted or Stale ECS Cache
- **Symptom:** `Cannot clear cache` or ECS reports false positive violations after branch switching.
- **Solution:** Always run `make csclear` before checking. The Makefile targets `cscheck` and `csfix` do this automatically.

### Pitfall 2: Memory Exhaustion in PHPStan
- **Symptom:** `Fatal error: Allowed memory size of X bytes exhausted`.
- **Solution:** Always pass `--memory-limit=1G` in the Composer script:
  `"phpstan": "@php vendor/bin/phpstan --memory-limit=1G analyse -c phpstan.dist.neon"`

### Pitfall 3: Doctrine Schema vs Migration Collisions
- **Symptom:** Running `bin/console doctrine:schema:update` causes migration errors or attempts to recreate Bolt core tables.
- **Solution (development):** Always run `doctrine:migrations:sync-metadata-storage -q` followed by `doctrine:migrations:version --add --all --no-interaction -q` immediately after schema updates (see `make db-update`).
- **Production:** never use `db-update` / `db-reset`; run `make db-migrate` (`doctrine:migrations:migrate`) so data migrations actually execute.

### Pitfall 4: `mixed` Errors at Level Max
- **Symptom:** `Cannot cast mixed to int.`, `Cannot access offset 'x' on mixed.` or `Parameter #1 ... expects string, mixed given.`, mostly on Bolt config values, `Content::getFieldValue()`, `json_decode()` and Doctrine query results.
- **Solution:** narrow the value where it enters the code instead of silencing the error:
  - **Config, field values, decoded JSON:** check the type (`is_string()`, `is_int()`, `is_scalar()`, `is_array()`) and fall back to a default. One small helper per type keeps it readable, e.g. `private function int(string $key, int $default): int` that returns `is_scalar($value) ? (int) $value : $default`.
  - **Doctrine `getResult()` / `getSingleColumnResult()`:** assign the result to a variable typed with `/** @var list<Entity> $rows */`. The DQL guarantees the type; PHPStan just can't see it.
  - **Casting `mixed`** (`(int) $value`, `(string) $value`) is itself an error at max: check first, then cast the scalar.
  - Don't reach max with a baseline or `@phpstan-ignore` comments.

### Pitfall 5: Switching a Project to a New PHP Version
- **Symptom:** after moving a project to a newer PHP (8.2 → 8.4, 8.4 → 8.5), CI fails on the old versions, ECS reports fixers of the new version (from 8.4 `MbStrFunctionsFixer`: `trim()` → `mb_trim()`), or a fresh `composer update` leaves dozens of new files behind.
- **Solution:** change every pin together, then resolve the dependencies on the new PHP:
  - `"php": "^8.5"` in `composer.json` (drop a direct `symfony/polyfill-php84` / `-php85` requirement: the functions are native now), `ARG PHP_VERSION=8.5` in the `Dockerfile`, and the CI versions from Step 5.
  - `composer update` running on PHP 8.5 (locally too: your shell's `php` and the IDE's interpreter), a fresh `vendor/` (`rm -rf vendor && composer install`), then `make csfix` for what ECS asks on the new version and `make stancheck`.
  - Keep `symfony.lock`. Without it Flex treats every package as new and runs all its recipes again. They add skeleton files Bolt projects don't use, such as `src/ApiResource/`, `templates/`, `webpack.config.js`, extra `config/routes/*.yaml` and a Postgres service in `compose.yaml`. If it was deleted anyway, keep the regenerated lock, restore the changed tracked files (`git checkout -- .gitignore compose.yaml`) and delete the new untracked ones.
  - Production must run the new PHP before the next deploy: Composer's platform check stops a `vendor/` built for `^8.5` with a fatal error on an older PHP.

### Pitfall 6: "The result cache file could not be read back"
- **Symptom:** PHPStan stops with an internal error about `…/phpstan/resultCache.php` while another project is analysed at the same time.
- **Cause:** without `tmpDir`, all projects of a machine share one cache in the system's temp folder; even one after the other they throw each other's results away.
- **Solution:** `tmpDir: var/cache/phpstan` in `phpstan.dist.neon`, as in `examples/phpstan.dist.neon`.
