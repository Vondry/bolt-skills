<?php

declare(strict_types=1);

/*
 * Rule checks of bolt-contenttypes for config/bolt/contenttypes.yaml. Reads the project's
 * configuration — never writes — and prints one line per result:
 *
 *   SECTION <title>
 *   PASS <message>
 *   WARN <message>
 *   FAIL <message>
 *
 * Usage: php check-contenttypes.php /path/to/bolt-project
 */

use Symfony\Component\Yaml\Yaml;

$project = $argv[1] ?? getcwd();
chdir($project);

if (! is_file('vendor/autoload.php')) {
    echo "FAIL vendor/autoload.php not found — run composer install first\n";
    exit(0);
}
require 'vendor/autoload.php';

const CT_FILE = 'config/bolt/contenttypes.yaml';

/** Field types whose value is text a visitor reads, so it differs per language. */
const TEXT_TYPES = ['text', 'textarea', 'html', 'markdown', 'redactor', 'article'];

/** Field names that hold the same value in every language (links, contacts, codes). */
const SHARED_NAME = '/(^|_)(url|link|href|email|e_?mail|phone|tel|ico|dic|code|linkedin|facebook|instagram|youtube|twitter)$/i';

/*
 * Reserved field names (rule 8). Twig resolves `record.<name>` and `item.<name>` to a method of
 * Bolt's entity before it looks for a field: a field named after a method is unreachable in
 * templates (or returns the wrong value). Sources: bolt/configuration-notices-widget
 * (Checks::$generalForbiddenFieldNames / $setForbiddenFieldNames) and the public getters of
 * Bolt\Entity\Content and Bolt\Entity\Field\SetField (bolt/core 6.1). Compared lowercase.
 * `slug` is a getter too, but it is Bolt's own slug field and resolves to it.
 */
// Field types Bolt prints as HTML by default (allow_html) that can hold plain text instead (rule 7).
const PLAIN_TEXT_TYPES = ['text', 'textarea'];

// Names of fields that hold plain text printed into attributes: titles, names, URLs, phones, e-mails.
const PLAIN_TEXT_NAME = '/^(title|name|heading|subtitle|alt)$|(^|_)(title|name|url|link|href|email|e_?mail|phone|tel|facebook|instagram|youtube|linkedin|twitter|whatsapp)$/i';

const RESERVED_FIELD_NAMES = [
    'array', 'author', 'authorname', 'cachekey', 'contenttype', 'createdat', 'defaultlocale',
    'definition', 'definitionfromcontenttypeconfig', 'depublishedat', 'extras', 'field',
    'fielddefined', 'fields', 'fieldvalue', 'fieldvalues', 'icon', 'id', 'listformat', 'locales',
    'modifiedat', 'publishedat', 'rawfields', 'status', 'statuses', 'taxonomies', 'taxonomydefined',
    'taxonomyvalues', 'toarray', 'twig',
];

/** Inside a `set` the item is a SetField: these names hit its methods (item.value → getValue()). */
const RESERVED_SET_FIELD_NAMES = [
    'allowempty', 'apivalue', 'content', 'contentselect', 'count', 'current', 'currentlocale',
    'defaultlocale', 'defaultvalue', 'definition', 'get', 'id', 'key', 'label', 'length', 'locale',
    'name', 'new', 'newtranslations', 'next', 'parent', 'parsedvalue', 'rewind', 'set', 'sortorder',
    'translatable', 'translations', 'twigvalue', 'type', 'usedefaultlocale', 'valid', 'value',
    'valueforeditor', 'version',
];

function out(string $kind, string $message): void
{
    echo $kind, ' ', $message, PHP_EOL;
}

function readYaml(string $file): ?array
{
    try {
        $data = Yaml::parseFile($file, Yaml::PARSE_CUSTOM_TAGS);
    } catch (Throwable $e) {
        out('FAIL', "{$file}: YAML error — " . $e->getMessage());

        return null;
    }

    return is_array($data) ? $data : [];
}

/**
 * @param array<string, string> $findings path => [kind, message]
 */
function checkFields(array $fields, string $prefix, bool $isLocalized, array &$findings, bool $inSet = false): void
{
    foreach ($fields as $name => $field) {
        if (! is_array($field)) {
            continue;
        }
        $path = $prefix . '.' . $name;
        $type = (string) ($field['type'] ?? '');

        if (preg_match('/[^\x20-\x7E]/', (string) $name) === 1) {
            $findings[] = ['FAIL', "{$path}: field name '{$name}' is not plain English ASCII — identifiers are English, only labels use the site language; rule 10"];
        }
        if (isset($field['values']) && is_array($field['values']) && array_is_list($field['values']) === false) {
            foreach (array_keys($field['values']) as $value) {
                if (preg_match('/[^\x20-\x7E]/', (string) $value) === 1) {
                    $findings[] = ['FAIL', "{$path}: select value '{$value}' is not plain English ASCII — keep the value English, put the site language in its label; rule 10"];
                }
            }
        }

        $lower = mb_strtolower((string) $name);
        if (in_array($lower, RESERVED_FIELD_NAMES, true)) {
            $findings[] = ['FAIL', "{$path}: field name '{$name}' is reserved by Bolt — Twig resolves it to a method of the record, not to the field (Bolt Configuration Notices warn about it); rename it, rule 8"];
        } elseif ($inSet && in_array($lower, RESERVED_SET_FIELD_NAMES, true)) {
            $findings[] = ['FAIL', "{$path}: field name '{$name}' inside a set is reserved — item.{$name} resolves to a method of Bolt's SetField; rename it, rule 8"];
        }

        if ($type === 'html') {
            $findings[] = ['FAIL', "{$path}: type: html — use redactor (body copy) or article (long-form); rule 1"];
        }
        if ($type === 'repeater') {
            $findings[] = ['FAIL', "{$path}: type: repeater does not exist since Bolt 5 — use collection + set; rule 4"];
        }
        $plainText = in_array($type, PLAIN_TEXT_TYPES, true) && ($field['allow_html'] ?? null) === false;
        if (in_array($type, ['redactor', 'article'], true) && ($field['sanitise'] ?? false) !== true) {
            $findings[] = ['FAIL', "{$path}: {$type} without sanitise: true — its HTML is printed unescaped (stored XSS); rule 7"];
        } elseif (($field['sanitise'] ?? null) === false && ! $plainText) {
            $findings[] = ['FAIL', "{$path}: sanitise: false on a field printed as HTML — its HTML is printed without cleaning (stored XSS); only a text / textarea with allow_html: false may turn cleaning off; rule 7"];
        } elseif ($plainText && ($field['sanitise'] ?? null) !== false) {
            $findings[] = ['WARN', "{$path}: allow_html: false without sanitise: false — the cleaner encodes & and Twig encodes it again (\"A &amp; B\" on the page); add sanitise: false; rule 7"];
        }
        // URLs, phone numbers, e-mail addresses and titles end up in attributes (href, alt, aria-label).
        // Printed as HTML (Bolt's default for text), a " in them ends the attribute.
        if (in_array($type, PLAIN_TEXT_TYPES, true) && ! $plainText && preg_match(PLAIN_TEXT_NAME, (string) $name) === 1) {
            $findings[] = ['WARN', "{$path}: {$type} '{$name}' holds plain text but Bolt prints it as HTML (a \" ends the attribute it is printed in) — add allow_html: false and sanitise: false; rule 7"];
        }
        if (! empty($field['allow_twig'])) {
            $findings[] = ['FAIL', "{$path}: allow_twig — the content runs as a server-side Twig template; rule 7"];
        }
        // A slug is generated from a text field (uses). Without any text field there is nothing to
        // generate it from: editors type it (a year, a code), which is fine.
        $textFields = array_filter($fields, static fn ($sibling): bool => is_array($sibling) && in_array($sibling['type'] ?? '', ['text', 'textarea'], true));
        if ($type === 'slug' && empty($field['uses']) && $textFields !== []) {
            $findings[] = ['FAIL', "{$path}: slug without uses (e.g. uses: [ " . array_key_first($textFields) . " ])"];
        }
        // A non-localized field holds one value for every language: editing it on the English
        // tab of the editor overwrites the Czech text. Fine for images, dates, numbers, links;
        // wrong for text a visitor reads.
        if ($isLocalized && in_array($type, TEXT_TYPES, true) && empty($field['localize']) && preg_match(SHARED_NAME, (string) $name) !== 1) {
            $findings[] = ['WARN', "{$path}: {$type} field without localize: true in a multilingual ContentType — one value for every language; rule 5"];
        }

        if (isset($field['fields']) && is_array($field['fields'])) {
            checkFields($field['fields'], $path, $isLocalized, $findings, $type === 'set');
        }
    }
}

out('SECTION', 'ContentTypes and fields (' . CT_FILE . ')');

$config = readYaml(CT_FILE);
if ($config === null) {
    exit(0);
}

$services = readYaml('config/services.yaml') ?? [];
$appLocales = array_values(array_filter(array_map('trim', explode('|', (string) ($services['parameters']['app_locales'] ?? '')))));

$findings = [];
$count = 0;
foreach ($config as $key => $definition) {
    if (! is_string($key) || str_starts_with($key, '__')) {
        continue;
    }
    if (! is_array($definition)) {
        $findings[] = ['FAIL', "{$key}: not a mapping of settings"];
        continue;
    }
    if (preg_match('/[^\x20-\x7E]/', $key) === 1) {
        $findings[] = ['FAIL', "{$key}: ContentType key is not plain English ASCII — use an English key and a localized name / slug; rule 10"];
    }
    ++$count;

    if (empty($definition['name']) && empty($definition['slug'])) {
        $findings[] = ['FAIL', "{$key}: neither name nor slug"];
    }
    // Bolt keys ContentTypes by slug, and without `slug:` it slugifies `name` — not the YAML key.
    // `homepage:` named "Úvod" becomes `uvod`, so setcontent 'homepage', config homepage: homepage
    // and contenttypes/homepage/… all miss it (rule 9).
    if (empty($definition['slug']) && ! empty($definition['name'])) {
        $inferred = (string) (new Symfony\Component\String\Slugger\AsciiSlugger())->slug((string) $definition['name'])->lower();
        if ($inferred !== $key) {
            $findings[] = ['FAIL', "{$key}: no slug, so Bolt uses '{$inferred}' (from name) instead of '{$key}' — set slug: explicitly; rule 9"];
        }
    }
    if (empty($definition['singular_name']) && empty($definition['singular_slug'])) {
        $findings[] = ['FAIL', "{$key}: neither singular_name nor singular_slug"];
    }
    if (empty($definition['fields']) || ! is_array($definition['fields'])) {
        $findings[] = ['FAIL', "{$key}: no fields"];
        continue;
    }

    if (! empty($definition['singleton'])) {
        $order = $definition['order'] ?? $definition['sort'] ?? null;
        if ($order !== '-id' && $order !== ['-id']) {
            $findings[] = ['FAIL', "{$key}: singleton without order: -id (currently " . var_export($order, true) . ') — templates could fetch an older record; rule 2'];
        }
    }

    $locales = (array) ($definition['locales'] ?? []);
    if ($locales !== [] && $appLocales !== []) {
        $unknown = array_diff($locales, $appLocales);
        if ($unknown !== []) {
            $findings[] = ['FAIL', "{$key}: locales [" . implode(', ', $unknown) . '] are not in app_locales [' . implode(', ', $appLocales) . ']'];
        }
    }
    if ($locales === [] && count($appLocales) > 1) {
        foreach ($definition['fields'] as $name => $field) {
            if (is_array($field) && ! empty($field['localize'])) {
                $findings[] = ['WARN', "{$key}: fields are localize: true ({$name}, …) but the ContentType has no locales — they cannot be translated; add locales"];
                break;
            }
        }
    }

    checkFields($definition['fields'], $key, $locales !== [], $findings);
}

if ($findings === []) {
    out('PASS', "{$count} ContentTypes follow every rule");
} else {
    $failures = count(array_filter($findings, static fn (array $f): bool => $f[0] === 'FAIL'));
    if ($failures === 0) {
        out('PASS', "{$count} ContentTypes: no rule broken (warnings below)");
    }
    foreach ($findings as [$kind, $message]) {
        out($kind, $message);
    }
}

// ------------------------------------------------------------------ taxonomies (rule 12)
out('SECTION', 'Taxonomies (config/bolt/taxonomy.yaml)');

$taxonomies = readYaml('config/bolt/taxonomy.yaml') ?? [];
$taxonomies = array_filter($taxonomies, static fn ($t, $k): bool => is_string($k) && ! str_starts_with($k, '__') && is_array($t), ARRAY_FILTER_USE_BOTH);
$usedBy = [];
foreach ($config as $key => $definition) {
    if (is_string($key) && is_array($definition) && ! str_starts_with($key, '__')) {
        foreach ((array) ($definition['taxonomy'] ?? []) as $taxonomy) {
            $usedBy[(string) $taxonomy][] = $key;
        }
    }
}
if ($taxonomies === []) {
    out('FAIL', 'config/bolt/taxonomy.yaml defines no taxonomy — Bolt then builds an empty route requirement and every request fails ("Routing requirement for "taxonomyslug" cannot be empty"). Use examples/taxonomy.placeholder.yaml (rule 12).');
}
$unused = [];
foreach ($taxonomies as $key => $taxonomy) {
    $slug = (string) ($taxonomy['slug'] ?? $key);
    $route = (string) ($taxonomy['singular_slug'] ?? $slug);
    if (isset($usedBy[$key]) || isset($usedBy[$slug])) {
        out('PASS', "{$key} (/{$route}/…) is used by " . implode(', ', $usedBy[$key] ?? $usedBy[$slug]));
    } elseif ($key === 'placeholder' && count($taxonomies) === 1) {
        out('PASS', 'no ContentType uses a taxonomy; only the placeholder that keeps Bolt routing (/placeholder/…)');
    } else {
        $unused[] = "{$key} (/{$route}/…)";
    }
}
if ($unused !== [] && $usedBy === []) {
    out('WARN', 'no ContentType uses a taxonomy, but taxonomy.yaml defines ' . implode(', ', $unused) . ' — every term URL is a page of the site. Replace the file with examples/taxonomy.placeholder.yaml (rule 12).');
} elseif ($unused !== []) {
    out('WARN', 'not used by any ContentType: ' . implode(', ', $unused) . ' — every term URL is a page of the site; remove them from taxonomy.yaml (rule 12).');
}
