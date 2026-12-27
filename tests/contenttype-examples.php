<?php

declare(strict_types=1);

/*
 * The ContentType examples of the skills follow the skills' own rules: every YAML block of a SKILL.md and every
 * example file that defines ContentTypes goes through bolt-contenttypes/scripts/check-contenttypes.php. A block
 * marked ❌ shows what not to do and is skipped; its ✅ part is checked. Fragments that only list fields are checked too.
 *
 *   php tests/contenttype-examples.php /path/to/bolt-project     (a project with vendor/, for symfony/yaml)
 */

use Symfony\Component\Yaml\Yaml;

$project = realpath($argv[1] ?? '') ?: exit("Usage: php tests/contenttype-examples.php /path/to/bolt-project\n");
require $project . '/vendor/autoload.php';
$root = dirname(__DIR__);

$sources = [];
foreach (glob($root . '/skills/*/SKILL.md') ?: [] as $file) {
    preg_match_all('/^```yaml\n(.*?)^```/ms', (string) file_get_contents($file), $blocks, PREG_OFFSET_CAPTURE);
    foreach ($blocks[1] as [$yaml, $offset]) {
        $yaml = preg_replace('/^# ❌.*?(?=^# ✅|\z)/msu', '', $yaml);
        $line = substr_count(substr((string) file_get_contents($file), 0, $offset), "\n") + 1;
        $sources[substr($file, strlen($root) + 1) . ':' . $line] = (string) $yaml;
    }
}
foreach (glob($root . '/skills/*/examples/*contenttypes*.yaml') ?: [] as $file) {
    $sources[substr($file, strlen($root) + 1)] = (string) file_get_contents($file);
}

$work = sys_get_temp_dir() . '/bolt-skills-ct-' . bin2hex(random_bytes(4));
mkdir($work . '/config/bolt', 0777, true);
symlink($project . '/vendor', $work . '/vendor');
file_put_contents($work . '/config/services.yaml', "parameters:\n  locale: cs\n  app_locales: cs|en|de\n");
copy($root . '/skills/bolt-contenttypes/examples/taxonomy.placeholder.yaml', $work . '/config/bolt/taxonomy.yaml');

$checked = 0;
$failed = 0;
foreach ($sources as $name => $yaml) {
    try {
        $data = Yaml::parse($yaml, Yaml::PARSE_CUSTOM_TAGS);
    } catch (Throwable) {
        continue; // a fragment that uses an anchor defined elsewhere
    }
    // A fragment of fields (every entry has a type) is checked as the fields of one ContentType.
    if (is_array($data) && $data !== [] && array_filter($data, static fn ($field): bool => ! is_array($field) || ! isset($field['type'])) === []) {
        $data = ['example' => ['name' => 'Example', 'singular_name' => 'Example', 'slug' => 'example', 'locales' => ['cs', 'en'], 'fields' => $data]];
        $yaml = Yaml::dump($data, 10);
    }
    // ContentTypes: at least one top-level key with a name and fields.
    $types = is_array($data) ? array_filter($data, static fn ($type): bool => is_array($type) && isset($type['name'], $type['fields'])) : [];
    if ($types === []) {
        continue;
    }
    ++$checked;
    file_put_contents($work . '/config/bolt/contenttypes.yaml', $yaml);
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/skills/bolt-contenttypes/scripts/check-contenttypes.php') . ' ' . escapeshellarg($work) . ' 2>&1', $output, $status);
    $problems = array_values(array_filter($output, static fn (string $line): bool => preg_match('/^(FAIL|WARN) /', $line) === 1));
    $output = [];
    echo($problems === [] && $status === 0 ? 'ok    ' : 'FAIL  '), $name, ' (', implode(', ', array_keys($types)), ")\n";
    foreach ($problems as $problem) {
        echo '      ', $problem, "\n";
    }
    $failed += $problems === [] && $status === 0 ? 0 : 1;
}

unlink($work . '/vendor');
array_map(unlink(...), glob($work . '/config/bolt/*') ?: []);
unlink($work . '/config/services.yaml');
rmdir($work . '/config/bolt');
rmdir($work . '/config');
rmdir($work);

echo "{$checked} examples checked, {$failed} break a rule\n";
exit($failed > 0 || $checked === 0 ? 1 : 0);
