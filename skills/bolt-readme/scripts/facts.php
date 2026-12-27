<?php

declare(strict_types=1);

/*
 * bolt-readme: prints the facts of a Bolt CMS 6 project that its README describes, read from the project itself —
 * so the README states what is true, not what someone remembers.
 *
 * Usage (project root):  php vendor/tomvondracek/bolt-skills/skills/bolt-readme/scripts/facts.php [--no-console]
 *
 * Reads composer.json / composer.lock, .env (names and hosts only — never secret values), config/services.yaml,
 * config/bolt/{config,contenttypes,menu}.yaml, the theme's theme.yaml and package.json, the Makefile, .gitlab-ci.yml,
 * src/, tests/, docs/, AGENTS.md and the SQLite database (record counts). With bin/console (unless --no-console) also
 * the routes and console commands the project adds to Bolt's.
 */

$project = getcwd();
if (! is_file($project . '/config/services.yaml')) {
    fwrite(STDERR, "Run from the Bolt project root.\n");
    exit(1);
}
$useConsole = ! in_array('--no-console', $argv, true);
require_once $project . '/vendor/autoload.php';

use Symfony\Component\Yaml\Yaml;

function yamlFile(string $file): array
{
    if (! is_file($file)) {
        return [];
    }
    try {
        $data = Yaml::parseFile($file, Yaml::PARSE_CUSTOM_TAGS);
    } catch (\Throwable) {
        return [];
    }

    return is_array($data) ? $data : [];
}

function line(string $text = ''): void
{
    echo $text . "\n";
}

function envValues(string $file): array
{
    if (! is_file($file)) {
        return [];
    }
    $values = [];
    foreach (file($file) ?: [] as $raw) {
        if (preg_match('/^\s*([A-Z][A-Z0-9_]*)=(.*)$/', $raw, $m) === 1) {
            $values[$m[1]] = trim(preg_replace('/\s+#.*$/', '', trim($m[2])) ?? '', "\"'");
        }
    }

    return $values;
}

$composer = json_decode((string) @file_get_contents($project . '/composer.json'), true) ?: [];
$lock = json_decode((string) @file_get_contents($project . '/composer.lock'), true) ?: [];
$packages = [];
foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $package) {
    $packages[$package['name']] = ['version' => ltrim((string) $package['version'], 'v'), 'type' => $package['type'] ?? '', 'description' => $package['description'] ?? ''];
}
$config = yamlFile($project . '/config/bolt/config.yaml');
$services = yamlFile($project . '/config/services.yaml');
$env = envValues($project . '/.env');
$theme = (string) ($config['theme'] ?? '');
$themeDir = $project . '/public/theme/' . $theme;
$themeYaml = yamlFile($themeDir . '/theme.yaml');

line('# Facts of ' . basename($project));
line();

// ------------------------------------------------------------------------------------------------- identity
line('## Identity');
line('- Site name: ' . ($config['sitename'] ?? '—') . (trim((string) ($config['payoff'] ?? '')) !== '' ? ' — ' . trim((string) $config['payoff']) : ''));
$hosts = [];
if (preg_match_all('/[a-z0-9-]+(?:\\\\?\.[a-z0-9-]+)+/i', (string) ($env['SYMFONY_TRUSTED_HOSTS'] ?? ''), $m) > 0) {
    foreach ($m[0] as $host) {
        $hosts[] = str_replace('\\', '', $host);
    }
}
line('- Trusted hosts (.env SYMFONY_TRUSTED_HOSTS): ' . ($env['SYMFONY_TRUSTED_HOSTS'] ?? '—') . ($hosts !== [] ? '  → ' . implode(', ', array_unique($hosts)) : ''));
line('- Admin path (bolt.backend_url): ' . ($services['parameters']['bolt.backend_url'] ?? '/bolt'));
line('- Canonical (.env BOLT_CANONICAL): ' . (($env['BOLT_CANONICAL'] ?? '') !== '' ? $env['BOLT_CANONICAL'] : 'empty (request host)'));
$contact = is_array($themeYaml['contact'] ?? null) ? $themeYaml['contact'] : [];
if (is_array($themeYaml['legal'] ?? null) && isset($themeYaml['legal']['operator'])) {
    line('- theme.yaml legal.operator: ' . $themeYaml['legal']['operator'] . (isset($themeYaml['legal']['dic']) ? ', DIČ ' . $themeYaml['legal']['dic'] : ''));
}
foreach (['name', 'company', 'ico', 'email', 'phone', 'address', 'url'] as $key) {
    if (isset($contact[$key]) && is_scalar($contact[$key])) {
        line("- theme.yaml contact.{$key}: " . preg_replace('/\s+/', ' ', (string) $contact[$key]));
    }
}
$remote = trim((string) @shell_exec('git -C ' . escapeshellarg($project) . ' remote get-url origin 2>/dev/null'));
line('- Git remote: ' . ($remote !== '' ? preg_replace('#//[^/@]+@#', '//', $remote) : '—'));
line();

// ------------------------------------------------------------------------------------------------- stack
line('## Stack');
line('- bolt/core ' . ($packages['bolt/core']['version'] ?? '?') . ', symfony/framework-bundle ' . ($packages['symfony/framework-bundle']['version'] ?? '?') . ', PHP constraint ' . ($composer['require']['php'] ?? '?') . ' (platform: ' . ($composer['config']['platform']['php'] ?? 'not pinned') . ')');
line('- Locale: ' . ($services['parameters']['locale'] ?? '?') . ', app_locales: ' . ($services['parameters']['app_locales'] ?? '?'));
line('- Timezone: ' . ($config['timezone'] ?? '—') . ', date format: ' . ($config['date_format'] ?? '—'));
foreach ($env as $name => $value) {
    if (preg_match('#^(sqlite|mysql|postgresql|pgsql)://#', $value) === 1) {
        $shown = preg_match('#^sqlite#', $value) === 1 ? $value : preg_replace('#//[^@/]*@#', '//***@', $value);
        line("- Database {$name}: {$shown}");
    }
}
line('- Mailer: ' . (isset($env['MAILER_DSN']) ? preg_replace('#^([a-z+]+)://.*?@?([^@/:]+)(:\d+)?.*$#', '$1 → $2', $env['MAILER_DSN']) : '—') . ' (value in .env, not shown)');
$extensions = array_filter($packages, static fn (array $p, string $name): bool => $p['type'] === 'bolt-extension' || preg_match('#^(appolodev|tomvondracek|bolt)/#', $name) === 1 && $name !== 'bolt/core', ARRAY_FILTER_USE_BOTH);
ksort($extensions);
line('- Bolt packages and extensions: ' . implode(', ', array_map(static fn (string $n, array $p): string => "{$n} {$p['version']}", array_keys($extensions), $extensions)));
$notable = [];
foreach (array_keys($composer['require'] ?? []) as $name) {
    if (! str_starts_with($name, 'ext-') && $name !== 'php' && ! isset($extensions[$name]) && ! preg_match('#^(symfony/|bolt/core$)#', $name)) {
        $notable[] = $name . ' ' . ($packages[$name]['version'] ?? '');
    }
}
line('- Other runtime packages: ' . ($notable !== [] ? implode(', ', $notable) : 'none'));
line();

// ------------------------------------------------------------------------------------------------- content model
line('## ContentTypes');
$cts = yamlFile($project . '/config/bolt/contenttypes.yaml');
$counts = [];
foreach ($env as $value) {
    if (preg_match('#^sqlite:///%kernel\.project_dir%/(var/data/[^?]+)#', $value, $m) === 1 && is_file($project . '/' . $m[1])) {
        try {
            $pdo = new PDO('sqlite:' . $project . '/' . $m[1]);
            $table = $pdo->query("select name from sqlite_master where type='table' and name like '%content' and name not like '%taxonomy%' order by length(name) limit 1")?->fetchColumn();
            if (is_string($table)) {
                foreach ($pdo->query("select content_type, status, count(*) from {$table} group by content_type, status")?->fetchAll(PDO::FETCH_NUM) ?: [] as [$type, $status, $count]) {
                    $counts[$type][$status] = (int) $count;
                }
            }
        } catch (\Throwable) {
        }
        break;
    }
}
$singletonValues = [];
if (isset($pdo, $table) && is_string($table)) {
    $prefix = substr($table, 0, -strlen('content'));
    foreach ($cts as $key => $ct) {
        if (! is_array($ct) || empty($ct['singleton']) || preg_match('/settings|nastaveni|contact|kontakt|footer|paticka|operator|provozovatel/i', (string) $key) !== 1) {
            continue;
        }
        $slug = (string) ($ct['slug'] ?? $key);
        $rows = $pdo->query("select f.name, t.value from {$prefix}field f join {$prefix}content c on c.id = f.content_id join {$prefix}field_translation t on t.translatable_id = f.id where c.content_type in (" . $pdo->quote((string) $key) . ', ' . $pdo->quote($slug) . ') and f.parent_id is null')?->fetchAll(PDO::FETCH_NUM) ?: [];
        foreach ($rows as [$name, $value]) {
            $decoded = json_decode((string) $value, true);
            $text = is_array($decoded) ? implode(' ', array_filter($decoded, 'is_string')) : (string) $value;
            $text = trim(preg_replace('/\s+/', ' ', strip_tags($text)) ?? '');
            if ($text !== '' && mb_strlen($text) <= 100 && ! preg_match('/password|heslo|secret/i', (string) $name)) {
                $singletonValues[$key][] = "{$name}: {$text}";
            }
        }
    }
}

line('| Key | Name | Slug / URL | Kind | Fields | Records (published / all) |');
line('| :--- | :--- | :--- | :--- | ---: | :--- |');
foreach ($cts as $key => $ct) {
    if (! is_array($ct) || str_starts_with((string) $key, '__')) {
        continue;
    }
    $slug = (string) ($ct['slug'] ?? $key);
    $kind = ! empty($ct['singleton']) ? 'singleton' : 'listing';
    if (! empty($ct['viewless'])) {
        $kind .= ', viewless';
    }
    $byStatus = $counts[$slug] ?? $counts[$key] ?? [];
    $fields = is_array($ct['fields'] ?? null) ? count($ct['fields']) : 0;
    $url = ! empty($ct['viewless']) ? '—' : '/' . $slug . (! empty($ct['singleton']) ? '' : ' , /' . ($ct['singular_slug'] ?? $slug) . '/{slug}');
    if (in_array((string) ($config['homepage'] ?? ''), [$key, $slug, $slug . '/1'], true) || str_starts_with((string) ($config['homepage'] ?? ''), $slug . '/')) {
        $url = '/ (homepage)';
    }
    line("| {$key} | " . ($ct['name'] ?? '') . " | {$url} | {$kind} | {$fields} | " . ($byStatus['published'] ?? 0) . ' / ' . array_sum($byStatus) . ' |');
}
foreach ($singletonValues as $key => $values) {
    line();
    line("Values of the `{$key}` singleton (short texts): " . implode(' · ', array_unique($values)));
}
line();

// ------------------------------------------------------------------------------------------------- navigation
line('## Menus (config/bolt/menu.yaml)');
foreach (yamlFile($project . '/config/bolt/menu.yaml') as $menu => $items) {
    if (! is_array($items)) {
        continue;
    }
    $labels = [];
    foreach ($items as $item) {
        if (is_array($item)) {
            $label = $item['label'] ?? '';
            $labels[] = (is_array($label) ? (string) reset($label) : (string) $label) . ' → ' . ($item['uri'] ?? $item['link'] ?? '?');
        }
    }
    line("- {$menu}: " . implode(' · ', $labels));
}
line();

// ------------------------------------------------------------------------------------------------- routes and commands
if ($useConsole && is_file($project . '/bin/console')) {
    $routes = json_decode((string) shell_exec('cd ' . escapeshellarg($project) . ' && php bin/console debug:router --format=json 2>/dev/null'), true);
    if (is_array($routes)) {
        line('## Routes the project adds (App\\ controllers, static pages, redirects)');
        $paths = array_column($routes, 'path');
        // routes the project defines itself (config/routes.yaml), whatever controller they use
        $own = array_keys(array_filter(yamlFile($project . '/config/routes.yaml'), static fn ($r): bool => is_array($r) && isset($r['path'])));
        foreach ($routes as $name => $route) {
            $controller = (string) ($route['defaults']['_controller'] ?? '');
            // a /{_locale}/… twin of a listed route adds nothing
            if (str_starts_with((string) $route['path'], '/{_locale}/') && in_array(substr((string) $route['path'], 10), $paths, true)) {
                continue;
            }
            if (in_array($name, $own, true) || str_starts_with($controller, 'App\\') || str_contains($controller, 'TemplateController') || str_contains($controller, 'RedirectController')) {
                $target = $route['defaults']['template'] ?? $route['defaults']['path'] ?? $route['defaults']['route']
                    ?? (isset($route['defaults']['contentTypeSlug']) ? 'record ' . $route['defaults']['contentTypeSlug'] . '/' . ($route['defaults']['slugOrId'] ?? '') : $controller);
                $twin = in_array('/{_locale}' . $route['path'], $paths, true) ? ' (also /{_locale}' . $route['path'] . ')' : '';
                line("- {$route['path']}{$twin} → " . (is_string($target) ? $target : json_encode($target)));
            }
        }
        line();
    }
    $commands = json_decode((string) shell_exec('cd ' . escapeshellarg($project) . ' && php bin/console list --format=json 2>/dev/null'), true);
    $app = array_filter($commands['commands'] ?? [], static fn (array $c): bool => str_starts_with((string) $c['name'], 'app:'));
    if ($app !== []) {
        line('## Console commands (app:*)');
        foreach ($app as $command) {
            line("- {$command['name']} — {$command['description']}");
        }
        line();
    }
}

// ------------------------------------------------------------------------------------------------- code
line('## src/');
$standard = ['Kernel.php', 'LocaleLinkExtension.php', 'LocaleGuardSubscriber.php', 'ThumbnailGuardSubscriber.php', 'ImageDimensionsExtension.php', 'FileSizeExtension.php', 'BoltAuthSecuritySubscriber.php', 'BoltAuthPasswordPolicyExtension.php'];
foreach (glob($project . '/src/*') ?: [] as $path) {
    $name = basename($path);
    if (is_dir($path)) {
        $files = count(array_filter(iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS))), static fn ($f): bool => $f->getExtension() === 'php'));
        if ($files > 0) {
            line("- {$name}/ ({$files} PHP files)");
        }
    } elseif (str_ends_with($name, '.php') && $name !== '.preload.php') {
        line("- {$name}" . (in_array($name, $standard, true) ? ' (bolt-skills standard)' : ''));
    }
}
line();

// ------------------------------------------------------------------------------------------------- theme
line('## Theme');
line("- Folder: public/theme/{$theme}, assets_version " . ($themeYaml['assets_version'] ?? '—'));
$package = json_decode((string) @file_get_contents($themeDir . '/package.json'), true) ?: [];
line('- npm scripts: ' . implode(', ', array_keys($package['scripts'] ?? [])));
line('- Build tools: ' . implode(', ', array_map(static fn (string $n, string $v): string => "{$n} {$v}", array_keys($package['devDependencies'] ?? []), $package['devDependencies'] ?? [])));
line('- Runtime libraries: ' . (($package['dependencies'] ?? []) !== [] ? implode(', ', array_keys($package['dependencies'])) : 'none'));
line();

// ------------------------------------------------------------------------------------------------- quality
line('## Commands');
$makefile = (string) @file_get_contents($project . '/Makefile');
if (preg_match_all('/^([a-zA-Z_-]+):.*?##\s*(.*)$/m', $makefile, $m, PREG_SET_ORDER) > 0) {
    foreach ($m as [, $target, $description]) {
        line("- make {$target} — {$description}");
    }
}
line('- composer scripts: ' . implode(', ', array_filter(array_keys($composer['scripts'] ?? []), static fn (string $s): bool => ! str_starts_with($s, 'pre-') && ! str_starts_with($s, 'post-') && $s !== 'auto-scripts')));
$ci = (string) @file_get_contents($project . '/.gitlab-ci.yml');
if ($ci !== '' && preg_match_all('/^([a-z][\w:.-]*):\s*$/m', $ci, $m) > 0) {
    line('- GitLab CI jobs: ' . implode(', ', array_filter($m[1], static fn (string $j): bool => ! in_array($j, ['stages', 'variables', 'default', 'include', 'workflow'], true))));
}
$tests = [];
foreach (glob($project . '/tests/*', GLOB_ONLYDIR) ?: [] as $dir) {
    $tests[] = basename($dir) . ' ' . count(glob($dir . '/{,*/,*/*/}*Test.php', GLOB_BRACE) ?: []);
}
line('- Test folders (files *Test.php): ' . ($tests !== [] ? implode(', ', $tests) : 'none'));
$smoke = yamlFile($project . '/tests/Smoke/smoke-pages.yaml');
if ($smoke !== []) {
    line('- Smoke pages listed: ' . count($smoke['pages'] ?? []) . ', sitemap limit ' . ($smoke['sitemap_limit'] ?? 200));
}
line();

// ------------------------------------------------------------------------------------------------- hosting
line('## Hosting hints');
line('- Root .htaccess (document root = project root): ' . (is_file($project . '/.htaccess') ? 'yes' : 'no') . ', public/.htaccess: ' . (is_file($project . '/public/.htaccess') ? 'yes' : 'no'));
line('- Docker files: ' . (is_file($project . '/Dockerfile') || is_file($project . '/compose.yaml') || is_file($project . '/docker-compose.yml') ? 'yes' : 'no'));
line('- var/data files: ' . implode(', ', array_map('basename', glob($project . '/var/data/*.{sqlite,db}', GLOB_BRACE) ?: [])));
line();

// ------------------------------------------------------------------------------------------------- docs
line('## Documentation in the repository');
$agents = (string) @file_get_contents($project . '/AGENTS.md');
if (preg_match_all('/^## (.+)$/m', $agents, $m) > 0) {
    line('- AGENTS.md sections: ' . implode(' · ', $m[1]));
}
foreach (glob($project . '/docs/*') ?: [] as $path) {
    line('- docs/' . basename($path) . (is_dir($path) ? '/' : ''));
}
line('- bolt-skills ' . ($packages['tomvondracek/bolt-skills']['version'] ?? '—'));
