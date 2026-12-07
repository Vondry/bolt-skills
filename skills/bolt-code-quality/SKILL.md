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
2. **PHPStan level max** via `phpstan.dist.neon`: The strictest type checking on `src/` with Symfony and Doctrine extension support.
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
└── var/cache/ecs/              # Cache directory for ECS runs (git-ignored, cleared by csclear)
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
    "phpstan": "@php vendor/bin/phpstan --memory-limit=1G analyse -c phpstan.dist.neon src"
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

```php
<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use PhpCsFixer\Fixer\Alias\MbStrFunctionsFixer;
use PhpCsFixer\Fixer\ArrayNotation\NoWhitespaceBeforeCommaInArrayFixer;
use PhpCsFixer\Fixer\ArrayNotation\WhitespaceAfterCommaInArrayFixer;
use PhpCsFixer\Fixer\Basic\BracesPositionFixer;
use PhpCsFixer\Fixer\CastNotation\LowercaseCastFixer;
use PhpCsFixer\Fixer\CastNotation\ShortScalarCastFixer;
use PhpCsFixer\Fixer\ClassNotation\ClassAttributesSeparationFixer;
use PhpCsFixer\Fixer\ClassNotation\FinalInternalClassFixer;
use PhpCsFixer\Fixer\ClassNotation\NoBlankLinesAfterClassOpeningFixer;
use PhpCsFixer\Fixer\ClassNotation\OrderedClassElementsFixer;
use PhpCsFixer\Fixer\ClassNotation\VisibilityRequiredFixer;
use PhpCsFixer\Fixer\ConstantNotation\NativeConstantInvocationFixer;
use PhpCsFixer\Fixer\ControlStructure\ControlStructureBracesFixer;
use PhpCsFixer\Fixer\ControlStructure\ControlStructureContinuationPositionFixer;
use PhpCsFixer\Fixer\ControlStructure\YodaStyleFixer;
use PhpCsFixer\Fixer\FunctionNotation\NativeFunctionInvocationFixer;
use PhpCsFixer\Fixer\FunctionNotation\PhpdocToReturnTypeFixer;
use PhpCsFixer\Fixer\FunctionNotation\ReturnTypeDeclarationFixer;
use PhpCsFixer\Fixer\Import\FullyQualifiedStrictTypesFixer;
use PhpCsFixer\Fixer\Import\NoLeadingImportSlashFixer;
use PhpCsFixer\Fixer\Import\OrderedImportsFixer;
use PhpCsFixer\Fixer\LanguageConstruct\DeclareEqualNormalizeFixer;
use PhpCsFixer\Fixer\LanguageConstruct\DeclareParenthesesFixer;
use PhpCsFixer\Fixer\LanguageConstruct\SingleSpaceAroundConstructFixer;
use PhpCsFixer\Fixer\Operator\ConcatSpaceFixer;
use PhpCsFixer\Fixer\Operator\IncrementStyleFixer;
use PhpCsFixer\Fixer\Operator\NewWithParenthesesFixer;
use PhpCsFixer\Fixer\Operator\TernaryOperatorSpacesFixer;
use PhpCsFixer\Fixer\Operator\UnaryOperatorSpacesFixer;
use PhpCsFixer\Fixer\Phpdoc\NoSuperfluousPhpdocTagsFixer;
use PhpCsFixer\Fixer\Phpdoc\PhpdocAlignFixer;
use PhpCsFixer\Fixer\Phpdoc\PhpdocAnnotationWithoutDotFixer;
use PhpCsFixer\Fixer\Phpdoc\PhpdocLineSpanFixer;
use PhpCsFixer\Fixer\Phpdoc\PhpdocSummaryFixer;
use PhpCsFixer\Fixer\PhpTag\BlankLineAfterOpeningTagFixer;
use PhpCsFixer\Fixer\PhpUnit\PhpUnitMethodCasingFixer;
use PhpCsFixer\Fixer\Semicolon\NoSinglelineWhitespaceBeforeSemicolonsFixer;
use PhpCsFixer\Fixer\Whitespace\NoTrailingWhitespaceFixer;
use PhpCsFixer\Fixer\Whitespace\StatementIndentationFixer;
use Symplify\CodingStandard\Fixer\ArrayNotation\ArrayListItemNewlineFixer;
use Symplify\CodingStandard\Fixer\ArrayNotation\ArrayOpenerAndCloserNewlineFixer;
use Symplify\CodingStandard\Fixer\ArrayNotation\StandaloneLineInMultilineArrayFixer;
use Symplify\CodingStandard\Fixer\Commenting\RemoveUselessDefaultCommentFixer;
use Symplify\CodingStandard\Fixer\Strict\BlankLineAfterStrictTypesFixer;
use Symplify\EasyCodingStandard\Config\ECSConfig;

return ECSConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/ecs.php',
    ])
    ->withCache('var/cache/ecs')
    ->withPreparedSets(psr12: true, common: true, cleanCode: true)
    ->withSkip([
        OrderedClassElementsFixer::class => null,
        YodaStyleFixer::class => null,
        IncrementStyleFixer::class => null,
        PhpdocAnnotationWithoutDotFixer::class => null,
        PhpdocSummaryFixer::class => null,
        PhpdocAlignFixer::class => null,
        NativeConstantInvocationFixer::class => null,
        NativeFunctionInvocationFixer::class => null,
        UnaryOperatorSpacesFixer::class => null,
        ArrayOpenerAndCloserNewlineFixer::class => null,
        ArrayListItemNewlineFixer::class => null,
    ])
    ->withRules([
        StandaloneLineInMultilineArrayFixer::class,
        BlankLineAfterStrictTypesFixer::class,
        RemoveUselessDefaultCommentFixer::class,
        PhpUnitMethodCasingFixer::class,
        FinalInternalClassFixer::class,
        MbStrFunctionsFixer::class,
        LowercaseCastFixer::class,
        ShortScalarCastFixer::class,
        BlankLineAfterOpeningTagFixer::class,
        NoLeadingImportSlashFixer::class,
        NewWithParenthesesFixer::class,
        NoBlankLinesAfterClassOpeningFixer::class,
        TernaryOperatorSpacesFixer::class,
        ReturnTypeDeclarationFixer::class,
        NoTrailingWhitespaceFixer::class,
        NoSinglelineWhitespaceBeforeSemicolonsFixer::class,
        NoWhitespaceBeforeCommaInArrayFixer::class,
        WhitespaceAfterCommaInArrayFixer::class,
        FullyQualifiedStrictTypesFixer::class,
        // The rules the deprecated BracesFixer used to bundle:
        ControlStructureBracesFixer::class,
        StatementIndentationFixer::class,
        SingleSpaceAroundConstructFixer::class,
        DeclareParenthesesFixer::class,
    ])
    ->withConfiguredRule(PhpdocToReturnTypeFixer::class, ['union_types' => false])
    ->withConfiguredRule(NoSuperfluousPhpdocTagsFixer::class, ['remove_inheritdoc' => false])
    ->withConfiguredRule(
        ConcatSpaceFixer::class,
        ['spacing' => 'one']
    )
    ->withConfiguredRule(
        OrderedImportsFixer::class,
        [
            'imports_order' => ['class', 'const', 'function'],
        ]
    )
    ->withConfiguredRule(
        DeclareEqualNormalizeFixer::class,
        ['space' => 'none']
    )
    // Replaces the deprecated BracesFixer with the same settings: braces of classes and
    // functions on the next line, of control structures and closures on the same line.
    ->withConfiguredRule(
        BracesPositionFixer::class,
        [
            'functions_opening_brace' => 'next_line_unless_newline_at_signature_end',
            'classes_opening_brace' => 'next_line_unless_newline_at_signature_end',
            'control_structures_opening_brace' => 'same_line',
            'anonymous_functions_opening_brace' => 'same_line',
            'anonymous_classes_opening_brace' => 'same_line',
            'allow_single_line_anonymous_functions' => false,
        ]
    )
    ->withConfiguredRule(ControlStructureContinuationPositionFixer::class, ['position' => 'same_line'])
    ->withConfiguredRule(
        VisibilityRequiredFixer::class,
        [
            'elements' => ['const', 'method', 'property'],
        ]
    )
    ->withConfiguredRule(
        PhpdocLineSpanFixer::class,
        ['property' => 'single']
    )
    ->withConfiguredRule(
        ClassAttributesSeparationFixer::class,
        ['elements' => ['property' => 'none', 'method' => 'one', 'const' => 'none']]
    );
```

* **Same settings as Bolt core, without its deprecated fixers.** Bolt's own `ecs.php` still uses `BracesFixer` and `NewWithBracesFixer`, which PHP-CS-Fixer 3 marks deprecated. This config uses their successors (`BracesPositionFixer`, `ControlStructureBracesFixer`, `ControlStructureContinuationPositionFixer`, `StatementIndentationFixer`, `SingleSpaceAroundConstructFixer`, `DeclareParenthesesFixer`, `NewWithParenthesesFixer`); on a test file with mixed brace styles both configs produce identical output.
* **`MbStrFunctionsFixer` is a risky fixer:** `csfix` rewrites `strlen()` to `mb_strlen()`, `substr()` to `mb_substr()` and so on. Right for text, wrong for byte counts (file sizes, binary data, `Content-Length`). Review its changes in the diff; for a file that must count bytes, skip the fixer for that path: `->withSkip([MbStrFunctionsFixer::class => [__DIR__ . '/src/SomeByteCounter.php']])`.

---

### Step 3: Configure PHPStan (`phpstan.dist.neon`)

Create `phpstan.dist.neon` at the root:

```neon
parameters:
    level: max

    paths:
        - src

    treatPhpDocTypesAsCertain: false
    reportUnmatchedIgnoredErrors: true
```

* **`level: max`**: Everything level 8 enforces (strict typing, no undefined properties, explicit return and parameter types, nullability), plus no unchecked `mixed`: a value PHPStan can't type, such as a Bolt config value, `Content::getFieldValue()`, decoded JSON or a Doctrine query result, must be narrowed before it is used (see Pitfall 4). Projects still on `level: 8` get a warning from `verify.sh`.
* **`treatPhpDocTypesAsCertain: false`**: Crucial in Symfony/Bolt environments where runtime doctrine entities or database hydrations may return values different from docblocks.

---

### Step 4: Configure `Makefile` Automation

Create or update the project's `Makefile`:

```makefile
.PHONY: help install install_prod start stop server cache csclear cscheck csfix stancheck audit db-update db-reset db-migrate
.DEFAULT_GOAL := help

help:
	@grep -E '(^[a-zA-Z_-]+:.*?##.*$$)|(^##)' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[32m%-30s\033[0m %s\n", $$1, $$2}' | sed -e 's/\[32m##/[33m/'

install: ## [dev] to install the project locally (runs db-update: drops tables Doctrine does not map — never on a server)
	composer install
	$(MAKE) db-update

install_prod: ## to install production dependencies (no dev packages, optimized autoloader)
	composer install --no-dev --optimize-autoloader

start: ## to start server
	symfony server:start -d
	cd public/theme/<theme_name> && npm run dev

stop: ## to stop server
	symfony server:stop

server: ## to start server
	symfony server:start -d

cache: ## to clean cache
	bin/console cache:clear

csclear: ## to clean cache and check coding style
	mkdir -p var/cache/ecs
	rm -rf var/cache/ecs/*

cscheck: ## to check coding style
	$(MAKE) csclear
	composer lint
	$(MAKE) stancheck

csfix: ## to fix coding style
	$(MAKE) csclear
	composer lint:fix
	$(MAKE) stancheck

stancheck: ## to run phpstan
	composer phpstan

# composer.json needs config.audit.abandoned "report": bolt/core 6 requires an abandoned package (Step 1)
audit: ## to check PHP and npm dependencies for known vulnerabilities (bolt-security-hardening)
	composer audit --locked
	cd public/theme/<theme_name> && npm audit --omit=dev

# DEVELOPMENT ONLY: `--complete` drops tables Doctrine does not map (e.g. tables created by other
# tools), and `migrations:version --add --all` marks every migration as executed WITHOUT running
# it, so data migrations shipped by Bolt or extensions are skipped. Use db-migrate on production.
db-update: ## [dev] to update schema database and mark migrations as applied
	bin/console doctrine:schema:update --complete --force
	bin/console doctrine:migrations:sync-metadata-storage -q
	bin/console doctrine:migrations:version --add --all --no-interaction -q

db-reset: ## [dev] to delete database and create an empty schema without fixtures (destroys all content)
	bin/console doctrine:schema:drop --force --full-database
	bin/console doctrine:schema:create -q
	bin/console doctrine:migrations:sync-metadata-storage -q
	bin/console doctrine:migrations:version --add --all --no-interaction -q

db-migrate: ## [prod] to run pending Doctrine migrations (what Bolt recommends after composer install/update)
	bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
```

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

```yaml
# GitLab CI: lint the Bolt CMS project (ECS + PHPStan) on PHP 8.5.
#
# Linting is defined via the composer scripts in composer.json:
#   composer lint     -> vendor/bin/ecs check       (Easy Coding Standard)
#   composer phpstan  -> vendor/bin/phpstan analyse  (level max on src/)

stages:
  - lint

# Shared setup for every lint job. Runs on the official PHP CLI image for the
# version under test, installs the extensions Bolt/Symfony needs and Composer,
# then pulls the dev dependencies (ecs, phpstan).
.lint:
  stage: lint
  image: php:${PHP_VERSION}-cli
  variables:
    COMPOSER_ALLOW_SUPERUSER: "1"
    COMPOSER_NO_INTERACTION: "1"
    IPE_VERSION: "2.12.0"   # https://github.com/mlocati/docker-php-extension-installer/releases
  cache:
    key: "composer-${PHP_VERSION}"
    paths:
      - vendor/
      - .composer-cache/
  before_script:
    # docker-php-extension-installer handles system libs + ext compilation. Pinned to a release
    # (not latest/), so a new upstream version cannot change the pipeline unnoticed.
    - curl -sSLf -o /usr/local/bin/install-php-extensions "https://github.com/mlocati/docker-php-extension-installer/releases/download/${IPE_VERSION}/install-php-extensions"
    - chmod +x /usr/local/bin/install-php-extensions
    - install-php-extensions intl gd zip pdo_mysql opcache exif bcmath
    # Composer's installer, checked against its published signature before it runs.
    - curl -sSLf -o composer-setup.php https://getcomposer.org/installer
    - test "$(curl -sSLf https://composer.github.io/installer.sig)" = "$(php -r "echo hash_file('sha384', 'composer-setup.php');")"
    - php composer-setup.php --install-dir=/usr/local/bin --filename=composer && rm composer-setup.php
    - export COMPOSER_CACHE_DIR="$CI_PROJECT_DIR/.composer-cache"
    - composer install --prefer-dist --no-progress --no-scripts

# One ECS run is enough, on the PHP version the project requires: some fixers depend on it
# (from 8.4 MbStrFunctionsFixer asks for mb_trim() instead of trim()), so it must match local.
ecs:
  extends: .lint
  variables:
    PHP_VERSION: "8.5"
  script:
    - composer lint

# The matrix starts at the PHP version the project requires; add each newer PHP release to it.
phpstan:
  extends: .lint
  parallel:
    matrix:
      - PHP_VERSION: [ "8.5" ]
  script:
    - composer phpstan

# Twig syntax validation for the theme. Not PHP-version dependent, so
# it runs once. Boots the Symfony kernel, which uses the committed .env config.
twig:
  extends: .lint
  variables:
    PHP_VERSION: "8.5"
  script:
    - php bin/console lint:twig public/theme/<theme_name>

# XLIFF syntax validation for the translation catalogues (messages.*.xlf).
# Catches malformed XML / invalid XLIFF before it reaches production.
xliff:
  extends: .lint
  variables:
    PHP_VERSION: "8.5"
  script:
    - php bin/console lint:xliff translations

# YAML syntax validation for the Symfony config. --parse-tags allows the custom
# tags (e.g. !php/const) used in the config files.
yaml:
  extends: .lint
  variables:
    PHP_VERSION: "8.5"
  script:
    - php bin/console lint:yaml config --parse-tags

# Known vulnerabilities in the locked PHP packages (bolt-security-hardening, Step 8). Also add a
# weekly pipeline schedule (Build → Pipeline schedules) so new advisories show up without a commit.
# Needs config.audit.abandoned "report" in composer.json: bolt/core 6 requires the abandoned
# composer/package-versions-deprecated, which fails the audit by default (audit.abandoned: fail).
composer-audit:
  extends: .lint
  variables:
    PHP_VERSION: "8.5"
  script:
    - composer audit --locked

# Known vulnerabilities in the theme's runtime npm packages (dev tooling is not shipped).
npm-audit:
  stage: lint
  image: node:22-alpine
  script:
    - cd public/theme/<theme_name> && npm audit --omit=dev --audit-level=high
```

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
6. Executes dry-run linting and static analysis if binaries are installed.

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
  `"phpstan": "@php vendor/bin/phpstan --memory-limit=1G analyse -c phpstan.dist.neon src"`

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
