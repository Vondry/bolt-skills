<?php

declare(strict_types=1);

/*
 * bolt-testing: static checks of the project's test setup. Prints SECTION / PASS / WARN / FAIL lines.
 *
 * Usage: php check-testing.php <project-dir>
 */

$project = rtrim($argv[1] ?? getcwd(), '/');
$examples = dirname(__DIR__) . '/examples';

function out(string $kind, string $message): void
{
    echo $kind . ' ' . $message . "\n";
}

function read(string $file): ?string
{
    return is_file($file) ? (string) file_get_contents($file) : null;
}

foreach (['vendor/autoload.php'] as $autoload) {
    if (is_file($project . '/' . $autoload)) {
        require_once $project . '/' . $autoload;
    }
}

// ---------------------------------------------------------------------------------------------------------------
out('SECTION', 'PHPUnit and its configuration');
$composer = json_decode(read($project . '/composer.json') ?? '{}', true);
$composer = is_array($composer) ? $composer : [];
if (isset($composer['require-dev']['phpunit/phpunit'])) {
    out('PASS', 'phpunit/phpunit ' . $composer['require-dev']['phpunit/phpunit'] . ' in require-dev');
} else {
    out('FAIL', 'phpunit/phpunit is not in require-dev — composer require --dev phpunit/phpunit (Step 1)');
}
if (! is_file($project . '/vendor/bin/phpunit')) {
    out('FAIL', 'vendor/bin/phpunit missing — composer install');
}

$xml = read($project . '/phpunit.dist.xml');
if ($xml === null) {
    out('FAIL', 'phpunit.dist.xml missing — copy examples/phpunit.dist.xml (Step 1)');
} else {
    foreach (['failOnDeprecation', 'failOnNotice', 'failOnWarning'] as $attribute) {
        preg_match('/' . $attribute . '="true"/', $xml) === 1
            ? out('PASS', "{$attribute}=\"true\"")
            : out('FAIL', "phpunit.dist.xml: {$attribute}=\"true\" missing — a deprecation or warning must fail the run");
    }
    if (preg_match('#<testsuite name="smoke">\s*<directory>tests/Smoke</directory>#', $xml) === 1) {
        out('PASS', 'test suite "smoke" runs tests/Smoke');
    } else {
        out('FAIL', 'phpunit.dist.xml: no <testsuite name="smoke"> with <directory>tests/Smoke</directory> (Step 2)');
    }
    if (preg_match('/defaultTestSuite="([^"]+)"/', $xml, $default) === 1 && ! in_array('smoke', array_map('trim', explode(',', $default[1])), true)) {
        out('PASS', "defaultTestSuite=\"{$default[1]}\" — the smoke test runs only on request (make smoke)");
    } else {
        out('FAIL', 'phpunit.dist.xml: no defaultTestSuite without "smoke" — a plain phpunit run (CI) would start the production server');
    }
    if (preg_match('#<testsuite name="[^"]+">\s*<directory>tests</directory>(?![\s\S]*?<exclude>tests/Smoke</exclude>)#', $xml) === 1
        && preg_match('#<directory>tests</directory>\s*<exclude>tests/Smoke</exclude>#', $xml) !== 1) {
        out('FAIL', 'phpunit.dist.xml: a suite runs the whole tests/ folder without <exclude>tests/Smoke</exclude>');
    }
}

$envTest = read($project . '/.env.test');
if ($envTest === null) {
    out('FAIL', '.env.test missing — copy examples/env.test (Step 1)');
} else {
    preg_match('/^KERNEL_CLASS=/m', $envTest) === 1 ? out('PASS', '.env.test sets KERNEL_CLASS') : out('FAIL', '.env.test: KERNEL_CLASS missing');
    preg_match('/^APP_DEBUG=1/m', $envTest) === 1
        ? out('PASS', '.env.test sets APP_DEBUG=1 (.env is production, debug off)')
        : out('WARN', '.env.test: APP_DEBUG=1 missing — with .env at APP_DEBUG=0 the test container is not rebuilt after a change');
}
$neon = read($project . '/phpstan.dist.neon');
if ($neon !== null) {
    $script = (string) (json_decode((string) read($project . '/composer.json'), true)['scripts']['phpstan'] ?? '');
    $own = preg_match('/analyse\b.*\s(src|tests)\b/', $script) === 1;
    $covered = $own ? preg_match('/analyse\b.*\stests\b/', $script) === 1 : preg_match('/^\s*-\s*tests\b/m', $neon) === 1;
    $covered
        ? out('PASS', 'static analysis covers tests/')
        : out('WARN', $own
            ? 'composer script phpstan names its own paths without tests — remove them, the paths belong in phpstan.dist.neon (Step 1)'
            : 'phpstan.dist.neon does not list tests — bash scripts/scaffold.sh adds it (Step 1)');
}
is_file($project . '/tests/bootstrap.php') ? out('PASS', 'tests/bootstrap.php') : out('FAIL', 'tests/bootstrap.php missing — copy examples/tests/bootstrap.php');

// ---------------------------------------------------------------------------------------------------------------
out('SECTION', 'Kernel and wiring tests');
foreach (['KernelTest.php', 'ServiceWiringTest.php'] as $file) {
    $path = $project . '/tests/Integration/' . $file;
    if (! is_file($path)) {
        out('WARN', "tests/Integration/{$file} missing — copy it from examples/tests/Integration (Step 1)");
    } elseif (read($path) !== read($examples . '/tests/Integration/' . $file)) {
        out('WARN', "tests/Integration/{$file} differs from the skill's example — the file is the same in every project; keep project checks in other tests");
    } else {
        out('PASS', "tests/Integration/{$file}");
    }
}

// ---------------------------------------------------------------------------------------------------------------
out('SECTION', 'Production smoke test (tests/Smoke)');
foreach (['ProductionServer.php', 'ProductionSmokeTest.php', 'router.php'] as $file) {
    $path = $project . '/tests/Smoke/' . $file;
    if (! is_file($path)) {
        out('FAIL', "tests/Smoke/{$file} missing — bash scripts/scaffold.sh (Step 2)");
    } elseif (read($path) !== read($examples . '/tests/Smoke/' . $file)) {
        out('WARN', "tests/Smoke/{$file} differs from the skill's example — update it (bash scripts/scaffold.sh --update) or keep the change on purpose");
    } else {
        out('PASS', "tests/Smoke/{$file}");
    }
}

$pagesFile = $project . '/tests/Smoke/smoke-pages.yaml';
if (! is_file($pagesFile)) {
    out('FAIL', 'tests/Smoke/smoke-pages.yaml missing — list the pages and what they must show (Step 3)');
} elseif (! class_exists(\Symfony\Component\Yaml\Yaml::class)) {
    out('WARN', 'symfony/yaml not installed: smoke-pages.yaml not checked');
} else {
    try {
        $config = \Symfony\Component\Yaml\Yaml::parseFile($pagesFile);
        $pages = is_array($config) && is_array($config['pages'] ?? null) ? $config['pages'] : [];
        $byPath = [];
        foreach ($pages as $page) {
            if (is_array($page) && is_string($page['path'] ?? null)) {
                $byPath[$page['path']] = $page;
            }
        }
        $home = $byPath['/'] ?? null;
        if ($home === null || ! is_string($home['title'] ?? null)) {
            out('FAIL', 'smoke-pages.yaml: no entry for / with a title');
        } elseif ($home['title'] === 'Example') {
            out('FAIL', "smoke-pages.yaml: still the example's title for / — put the site's name there (Step 3)");
        } else {
            out('PASS', 'smoke-pages.yaml: / must show "' . $home['title'] . '"');
        }
        $notFound = array_filter($byPath, static fn (array $page): bool => ($page['status'] ?? 200) === 404);
        $notFound !== [] ? out('PASS', 'smoke-pages.yaml: a 404 page is checked') : out('WARN', 'smoke-pages.yaml: no page with status: 404 — the helper page is not checked');
        $withExpectations = array_filter($byPath, static fn (array $page): bool => isset($page['title']) || isset($page['h1']) || isset($page['contains']));
        count($withExpectations) >= 3
            ? out('PASS', 'smoke-pages.yaml: ' . count($byPath) . ' pages, ' . count($withExpectations) . ' with expected texts')
            : out('WARN', 'smoke-pages.yaml: fewer than 3 pages with a title / h1 / contains — add the main pages of the menu');
    } catch (\Throwable $exception) {
        out('FAIL', 'smoke-pages.yaml: ' . $exception->getMessage());
    }
}

// ---------------------------------------------------------------------------------------------------------------
out('SECTION', 'Commands and CI');
$scripts = is_array($composer['scripts'] ?? null) ? $composer['scripts'] : [];
isset($scripts['test']) ? out('PASS', 'composer test') : out('WARN', 'composer.json: no "test" script (Step 4)');
isset($scripts['smoke']) ? out('PASS', 'composer smoke') : out('WARN', 'composer.json: no "smoke" script (Step 4)');
$makefile = read($project . '/Makefile') ?? '';
foreach (['test', 'smoke'] as $target) {
    preg_match('/^' . $target . ':/m', $makefile) === 1 ? out('PASS', "make {$target}") : out('WARN', "Makefile: no {$target} target (examples/Makefile_snippet)");
}
$ci = read($project . '/.gitlab-ci.yml');
if ($ci !== null) {
    preg_match('/phpunit|composer test/', $ci) === 1
        ? out('PASS', '.gitlab-ci.yml runs the tests')
        : out('WARN', '.gitlab-ci.yml does not run PHPUnit (examples/gitlab-ci_snippet.yml)');
}
