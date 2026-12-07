<?php

declare(strict_types=1);

/*
 * bolt-readme: checks the project's README.md. Prints SECTION / PASS / WARN / FAIL lines.
 *
 * Usage: php check-readme.php <project-dir>
 */

$project = rtrim($argv[1] ?? getcwd(), '/');

function out(string $kind, string $message): void
{
    echo $kind . ' ' . $message . "\n";
}

if (is_file($project . '/vendor/autoload.php')) {
    require_once $project . '/vendor/autoload.php';
}

function yamlFile(string $file): array
{
    if (! is_file($file) || ! class_exists(\Symfony\Component\Yaml\Yaml::class)) {
        return [];
    }
    try {
        $data = \Symfony\Component\Yaml\Yaml::parseFile($file, \Symfony\Component\Yaml\Yaml::PARSE_CUSTOM_TAGS);
    } catch (\Throwable) {
        return [];
    }

    return is_array($data) ? $data : [];
}

const REQUIRED = ['At a glance', 'Content model', 'Local development', 'Deployment'];
const RECOMMENDED = ['Pages and URLs', 'Custom code', 'Theme', 'Quality and tests', 'Operations', 'Further reading'];

// -----------------------------------------------------------------------------------------------------------------
out('SECTION', 'README.md exists and describes this project');
$readme = is_file($project . '/README.md') ? (string) file_get_contents($project . '/README.md') : null;
if ($readme === null) {
    out('FAIL', 'README.md missing — write it from examples/README.template.md (Step 2)');
    exit(0);
}
// Headings, title and placeholders are read outside fenced code blocks; secrets are searched everywhere.
$prose = preg_replace('/^```.*?^```/ms', '', $readme) ?? $readme;
$stock = ['Bolt 5 standard project skeleton', 'Bolt 4 standard project skeleton', 'Welcome! This is a Bolt', 'set up using `composer create-project`', 'Disclaimer**: Docker is not used by the Bolt core'];
$found = array_values(array_filter($stock, static fn (string $s): bool => str_contains($readme, $s)));
$found === [] ? out('PASS', 'no text of the stock bolt/project README') : out('FAIL', 'still the stock bolt/project README ("' . $found[0] . '") — replace it (Step 2)');
// placeholders of the template, outside inline code (`webroot/domains/<domain>/` is a real path)
if (preg_match('/<(?:[A-Z][^<>\n]{2,60}|domain|theme|key|url|…)>/u', (string) preg_replace('/`[^`\n]*`/', '', $prose), $m) === 1) {
    out('FAIL', 'template placeholder left: ' . $m[0]);
}
if (preg_match('/^# (.+)$/m', $prose, $title) === 1) {
    out('PASS', 'title: ' . trim($title[1]));
} else {
    out('FAIL', 'no "# <Site name>" title');
}

// -----------------------------------------------------------------------------------------------------------------
out('SECTION', 'Sections');
preg_match_all('/^## (.+?)\s*$/m', $prose, $headings);
$headings = array_map('trim', $headings[1]);
foreach (REQUIRED as $section) {
    in_array($section, $headings, true) ? out('PASS', "## {$section}") : out('FAIL', "## {$section} missing (examples/README.template.md)");
}
$missing = array_diff(RECOMMENDED, $headings);
$missing === [] ? out('PASS', 'every recommended section present') : out('WARN', 'recommended sections missing: ' . implode(', ', $missing) . ' (fine when they would be empty — say so in one line instead)');

// -----------------------------------------------------------------------------------------------------------------
out('SECTION', 'Facts still true');
$config = yamlFile($project . '/config/bolt/config.yaml');
$theme = (string) ($config['theme'] ?? '');
if ($theme !== '') {
    str_contains($readme, $theme) ? out('PASS', "theme folder {$theme}") : out('FAIL', "the theme folder public/theme/{$theme} is not named");
}
$cts = yamlFile($project . '/config/bolt/contenttypes.yaml');
$absent = [];
foreach ($cts as $key => $ct) {
    if (! is_array($ct) || str_starts_with((string) $key, '__')) {
        continue;
    }
    if (preg_match('/`' . preg_quote((string) $key, '/') . '`|\b' . preg_quote((string) $key, '/') . '\b/u', $readme) !== 1) {
        $absent[] = $key;
    }
}
$absent === [] ? out('PASS', 'every ContentType (' . count(array_filter(array_keys($cts), static fn ($k): bool => ! str_starts_with((string) $k, '__'))) . ') is described') : out('FAIL', 'ContentTypes not in the README: ' . implode(', ', $absent) . ' — the content model changed (Step 4)');
if (preg_match_all('/`([a-z][a-z0-9_]*)`\s*\(/', $readme, $m) > 0 && $cts !== []) {
    $stale = array_diff(array_unique($m[1]), array_map('strval', array_keys($cts)));
    $stale = array_filter($stale, static fn (string $k): bool => preg_match('/^(make|composer|npm|php|bin)$/', $k) !== 1);
    if ($stale !== [] && preg_match('/## Content model(.*?)(\n## |\z)/s', $readme, $section) === 1) {
        $stale = array_filter($stale, static fn (string $k): bool => str_contains($section[1], '`' . $k . '` ('));
        if ($stale !== []) {
            out('FAIL', 'the content model names ContentTypes that no longer exist: ' . implode(', ', $stale));
        }
    }
}
$makefile = is_file($project . '/Makefile') ? (string) file_get_contents($project . '/Makefile') : '';
if (preg_match_all('/\bmake ([a-z][a-z0-9_-]*)/', $readme, $m) > 0) {
    $unknown = array_filter(array_unique($m[1]), static fn (string $t): bool => preg_match('/^' . preg_quote($t, '/') . ':/m', $makefile) !== 1);
    $unknown === [] ? out('PASS', 'every `make` target named exists') : out('FAIL', 'make targets that do not exist: ' . implode(', ', $unknown));
}
$lock = json_decode((string) @file_get_contents($project . '/composer.lock'), true) ?: [];
foreach ($lock['packages'] ?? [] as $package) {
    if ($package['name'] === 'bolt/core') {
        $version = ltrim((string) $package['version'], 'v');
        if (preg_match('/Bolt (?:CMS )?(6\.\d+\.\d+)/', $readme, $v) === 1) {
            $v[1] === $version ? out('PASS', "Bolt {$version}") : out('WARN', "README says Bolt {$v[1]}, composer.lock has {$version}");
        }
    }
}
$env = is_file($project . '/.env') ? (string) file_get_contents($project . '/.env') : '';
if (preg_match("/^SYMFONY_TRUSTED_HOSTS=['\"]?(.+?)['\"]?\s*$/m", $env, $h) === 1 && preg_match('/([a-z0-9-]+)\\\\?\.([a-z]{2,})/i', $h[1], $host) === 1) {
    str_contains($readme, $host[1] . '.' . $host[2]) ? out('PASS', "domain {$host[1]}.{$host[2]}") : out('WARN', "the production domain ({$host[1]}.{$host[2]}) is not named");
}
// relative links
if (preg_match_all('/\]\((?!https?:|mailto:|#)([^)\s#]+)/', $readme, $m) > 0) {
    $broken = array_filter(array_unique($m[1]), static fn (string $p): bool => ! file_exists($project . '/' . $p));
    $broken === [] ? out('PASS', 'every relative link points at a file') : out('FAIL', 'links to files that do not exist: ' . implode(', ', $broken));
}

// -----------------------------------------------------------------------------------------------------------------
out('SECTION', 'No secrets');
$secrets = [];
foreach (['.env', '.env.local', '.env.prod', '.env.prod.local'] as $file) {
    foreach (is_file($project . '/' . $file) ? file($project . '/' . $file) ?: [] : [] as $line) {
        if (preg_match('/^\s*([A-Z0-9_]*(SECRET|PASSWORD|PASS|KEY|TOKEN|DSN|DATABASE_URL)[A-Z0-9_]*)=(.+)$/', $line, $m) === 1) {
            $value = trim(preg_replace('/\s+#.*$/', '', trim($m[3])) ?? '', "\"'");
            // a DSN is only secret in its credentials
            if (preg_match('#^[a-z0-9+]+://([^:@/]+):([^@]+)@#', $value, $credentials) === 1) {
                $value = $credentials[2];
            } elseif (str_contains($m[1], 'DSN') || str_contains($m[1], 'DATABASE_URL')) {
                continue;
            }
            if (mb_strlen($value) >= 6 && str_contains($readme, $value)) {
                $secrets[] = $m[1] . " (from {$file})";
            }
        }
    }
}
if (preg_match('/-----BEGIN [A-Z ]*PRIVATE KEY-----|\b[a-z0-9+]+:\/\/[^\s:@\/]+:[^\s@\/]{3,}@/i', $readme, $m) === 1) {
    $secrets[] = 'credentials in the text (' . mb_substr($m[0], 0, 20) . '…)';
}
$secrets === [] ? out('PASS', 'no value of a secret from .env / .env.local, no credentials in URLs') : out('FAIL', 'secrets in the README: ' . implode(', ', $secrets) . ' — name where they live, never the value');

$size = strlen($readme);
$size > 40000 ? out('WARN', 'README is ' . round($size / 1024) . ' KB — keep it an overview; details belong in docs/ or AGENTS.md') : out('PASS', round($size / 1024, 1) . ' KB');
