<?php

declare(strict_types=1);

/*
 * Record values printed into HTML attributes (SKILL.md section 4, Escaping).
 *
 * Usage: php check-attribute-values.php <theme-dir> [config/bolt/contenttypes.yaml]
 *
 * Prints one "FAIL …" or "WARN …" line per finding; no output when everything is fine.
 *
 * - FAIL: a field Bolt prints as HTML (a text / textarea without `allow_html: false`, any rich-text
 *   field) printed into an attribute. Bolt hands it to Twig as markup Twig never escapes, and the
 *   HTML cleaner leaves `"` alone — a `"` in the value ends the attribute. Fix the field
 *   (bolt-contenttypes rule 7: allow_html: false + sanitise: false), not the template.
 * - WARN: the same with |e or |striptags — safe, but the cleaner already encoded `&`, so the page
 *   shows "A &amp; B".
 * - FAIL: Bolt's |title, |excerpt or |plaintext in an attribute without a final |e — Bolt marks
 *   their result HTML-safe without escaping it.
 * - FAIL: a text field printed as the URL of href / src / action (the value starts with it) without
 *   a scheme check in the same template (`{% if url matches '{^https?://}i' %}`): escaping keeps
 *   `"` out, not `javascript:`.
 *
 * - FAIL: a plain-text field (allow_html: false + sanitise: false) printed with |raw anywhere — it is never cleaned.
 *   WARN: such a field handed to a variable (`heading: record.title`) that some template prints with |raw.
 *
 * Values the template takes from the configuration (`{% set contact = config.get('theme/contact') %}`, also
 * through further variables and loops) or from a literal list in the template are not record values, even when
 * a ContentType has a field of the same name.
 *
 * bolt-auth/ (bolt-auth-screens, values from theme.yaml) is skipped.
 *
 * Field names come from contenttypes.yaml (also inside collections and sets). A name that is plain
 * text in one ContentType and HTML in another gives a WARN instead of a FAIL.
 */

if ($argc < 2 || ! is_dir($argv[1])) {
    fwrite(STDERR, "Usage: php check-attribute-values.php <theme-dir> [contenttypes.yaml]\n");
    exit(2);
}
$themeDir = rtrim($argv[1], '/');
$ctFile = $argv[2] ?? 'config/bolt/contenttypes.yaml';

const HTML_TYPES = ['text', 'textarea', 'html', 'markdown', 'redactor', 'article'];
const URL_ATTRIBUTES = ['href', 'src', 'action', 'formaction', 'poster', 'srcset', 'data-href', 'data-src'];
const SAFE_BOLT_FILTERS = ['title', 'excerpt', 'plaintext'];
const ESCAPE_FILTERS = ['e', 'escape', 'striptags', 'length', 'slug', 'date', 'localdate', 'format_bytes', 'url_encode', 'json_encode', 'number_format', 'round', 'abs', 'thumbnail', 'image', 'link'];

/** @var array<string, array{html: bool, plain: bool}> $fields */
$fields = [];
if (is_file($ctFile)) {
    $yaml = parseYaml($ctFile);
    foreach ($yaml as $key => $contentType) {
        if (! is_array($contentType) || str_starts_with((string) $key, '__') || ! is_array($contentType['fields'] ?? null)) {
            continue;
        }
        collectFields($contentType['fields'], $fields);
    }
}

$findings = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($themeDir, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    // bolt-auth/: the sign-in screens of bolt-auth-screens, whose values come from theme.yaml (own verify.sh)
    if (! $file->isFile() || $file->getExtension() !== 'twig' || preg_match('#/(node_modules|bolt-auth)/#', $file->getPathname()) === 1) {
        continue;
    }
    $path = $file->getPathname();
    $source = (string) file_get_contents($path);
    // Twig comments out, keeping line numbers.
    $code = preg_replace_callback('/\{#.*?#\}/s', static fn (array $m): string => str_repeat("\n", substr_count($m[0], "\n")), $source) ?? $source;

    $attribute = '/\s([A-Za-z_:@][-A-Za-z0-9_:.@]*)\s*=\s*"((?:\{\{.*?\}\}|\{%.*?%\}|[^"{]|\{(?![{%]))*)"/s';
    if (preg_match_all($attribute, $code, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
        continue;
    }
    foreach ($matches as $match) {
        $name = strtolower($match[1][0]);
        if ($name === 'class' || $name === 'id' || str_starts_with($name, 'x-') || str_starts_with($name, ':') || str_starts_with($name, '@')) {
            continue;
        }
        $line = substr_count(substr($code, 0, $match[0][1]), "\n") + 1;
        $where = substr($path, strlen($themeDir) + 1) . ":{$line} {$name}=\"…\"";
        preg_match_all('/\{\{-?\s*(.*?)\s*-?\}\}/s', $match[2][0], $prints);
        // The scheme matters only when the value starts with the printed expression (not "tel:{{ … }}").
        $startsWithPrint = str_starts_with(ltrim($match[2][0]), '{{');
        foreach ($prints[1] as $index => $expression) {
            checkExpression($expression, $name, $where, $code, $fields, $findings, $startsWithPrint && $index === 0);
        }
    }
}

// A plain-text field (allow_html: false + sanitise: false) is never cleaned: printed with |raw it is the editor's
// markup on the page. Direct prints fail; a plain field handed to a variable some template prints raw warns.
$plainFields = array_keys(array_filter($fields, static fn (array $info): bool => $info['plain']));
$rawVariables = [];
$sources = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($themeDir, FilesystemIterator::SKIP_DOTS)) as $file) {
    if (! $file->isFile() || $file->getExtension() !== 'twig' || preg_match('#/(node_modules|bolt-auth)/#', $file->getPathname()) === 1) {
        continue;
    }
    $source = (string) file_get_contents($file->getPathname());
    $sources[$file->getPathname()] = preg_replace_callback('/\{#.*?#\}/s', static fn (array $m): string => str_repeat("\n", substr_count($m[0], "\n")), $source) ?? $source;
}
foreach ($sources as $code) {
    if (preg_match_all('/\{\{-?\s*([a-z_]\w*)\s*(?:\|\s*\w+(?:\([^)]*\))?\s*)*\|\s*raw\b/i', $code, $m) > 0) {
        foreach ($m[1] as $variable) {
            $rawVariables[strtolower($variable)] = true;
        }
    }
}
foreach ($sources as $path => $code) {
    $relative = substr($path, strlen($themeDir) + 1);
    if (preg_match_all('/\{\{-?\s*(.*?)\s*-?\}\}/s', $code, $prints, PREG_OFFSET_CAPTURE) > 0) {
        foreach ($prints[1] as [$expression, $offset]) {
            if (preg_match('/\|\s*raw\s*$/', $expression) !== 1 || (str_contains($expression, 'striptags') && str_contains($expression, '&quot;'))) {
                continue;
            }
            if (preg_match_all('/(?<![\w.|])[a-z_]\w*(?:\.\w+)+/i', $expression, $paths) > 0) {
                foreach ($paths[0] as $fieldPath) {
                    $segments = explode('.', $fieldPath);
                    $leaf = strtolower((string) end($segments));
                    if (in_array($leaf, $plainFields, true)) {
                        $line = substr_count(substr($code, 0, $offset), "\n") + 1;
                        $level = $fields[$leaf]['html'] ? 'WARN' : 'FAIL';
                        $findings[] = "{$level} {$relative}:{$line}: {$fieldPath} is plain text (sanitise: false" . ($fields[$leaf]['html'] ? ' in some ContentTypes' : '') . ") and printed with |raw — the editor's markup reaches the page uncleaned; drop |raw";
                    }
                }
            }
        }
    }
    foreach ($plainFields as $field) {
        $pattern = '/\b([a-z_]\w*)\s*(?::|=)\s*(?:[a-z_]\w*\.)+' . preg_quote($field, '/') . '\b(?!\s*\()/i';
        if (preg_match_all($pattern, $code, $flows, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) > 0) {
            foreach ($flows as $flow) {
                if (isset($rawVariables[strtolower($flow[1][0])])) {
                    $line = substr_count(substr($code, 0, $flow[0][1]), "\n") + 1;
                    $findings[] = "WARN {$relative}:{$line}: plain-text field {$field} is passed as '{$flow[1][0]}', which a template prints with |raw — make sure that print does not receive it";
                }
            }
        }
    }
}

foreach (array_unique($findings) as $finding) {
    echo $finding . "\n";
}
exit(0);

/**
 * @param array<string, array{html: bool, plain: bool}> $fields
 * @param list<string> $findings
 */
function checkExpression(string $expression, string $attribute, string $where, string $code, array $fields, array &$findings, bool $isUrlStart): void
{
    $outside = preg_replace('/(["\']).*?(?<!\\\)\1/s', '""', $expression) ?? $expression; // string literals out
    $filters = [];
    if (preg_match_all('/\|\s*([a-z_]+)/', $outside, $f) > 0) {
        $filters = $f[1];
    }
    $last = $filters === [] ? null : end($filters);
    $escaped = $last !== null && in_array($last, ESCAPE_FILTERS, true);
    // An HTML field as attribute text: |striptags|replace({'"': '&quot;'})|raw — no tag left, the quote replaced,
    // entities kept (section 4).
    $attributeText = $last === 'raw' && in_array('striptags', $filters, true) && str_contains($expression, '&quot;');
    if ($attributeText) {
        return;
    }

    foreach (SAFE_BOLT_FILTERS as $safe) {
        if (in_array($safe, $filters, true) && ! in_array($last, ['e', 'escape'], true)) {
            $findings[] = "FAIL {$where}: Bolt's |{$safe} is printed unescaped (marked HTML-safe) — add |e at the end: {{ {$expression} }}";
        }
    }

    // Function calls that build or filter URLs themselves.
    if (preg_match('/^\s*(locale_link|path|url|asset|absolute_url|relative_path)\s*\(/', $outside) === 1) {
        return;
    }

    preg_match_all('/(?<![\w.|])([a-z_][a-z0-9_]*(?:\.[a-z_][a-z0-9_]*)+)(?!\s*\()/i', $outside, $paths);
    foreach (array_unique($paths[1]) as $fieldPath) {
        $segments = explode('.', $fieldPath);
        $field = strtolower((string) end($segments));
        if (isset($fields[$field]) && isSiteData($segments[0], $code)) {
            continue;
        }
        if (! isset($fields[$field]) || in_array($segments[count($segments) - 2] ?? '', ['image', 'file', 'logo', 'photo', 'thumbnail'], true)) {
            continue;
        }
        $info = $fields[$field];
        if ($info['html'] && ! $escaped) {
            $level = $info['plain'] ? 'WARN' : 'FAIL';
            $findings[] = "{$level} {$where}: {$fieldPath} is printed as HTML (Bolt's default for text) — a \" in it ends the attribute; give the field allow_html: false + sanitise: false (bolt-contenttypes rule 7)" . ($info['plain'] ? ' in every ContentType that defines it' : '');
        } elseif ($info['html'] && in_array($last, ['e', 'escape', 'striptags'], true)) {
            $findings[] = "WARN {$where}: {$fieldPath}|{$last} — safe, but the cleaner already encoded &, so the page shows &amp;; make the field plain text (bolt-contenttypes rule 7) and drop the filter";
        }
        if ($isUrlStart && in_array($attribute, URL_ATTRIBUTES, true) && ! hasSchemeCheck($code, $fieldPath)) {
            $findings[] = "FAIL {$where}: {$fieldPath} is used as a URL without a scheme check — escaping does not stop javascript: URLs; wrap it in {% if {$fieldPath} matches '{^(https?://|mailto:|tel:)}i' %} (section 4, Escaping)";
        }
    }
}

/**
 * Whether every definition of a variable in the template leads to the configuration or to a literal.
 * A variable the template does not define comes from outside and may be a record: false.
 *
 * @param list<string> $seen
 */
function isSiteData(string $variable, string $code, array $seen = []): bool
{
    if (in_array($variable, ['config', 'theme'], true)) {
        return true;
    }
    if (in_array($variable, $seen, true)) {
        return true; // {% set contact = contact.toArray() %}: decided by the other definition
    }
    $seen[] = $variable;
    $name = preg_quote($variable, '/');
    preg_match_all('/\{%-?\s*set\s+' . $name . '\s*=\s*(.*?)\s*-?%\}/s', $code, $sets);
    preg_match_all('/\{%-?\s*for\s+(?:\w+\s*,\s*)?' . $name . '\s+in\s+(.*?)\s*-?%\}/s', $code, $loops);
    $onlyItself = true;
    foreach ([...$sets[1], ...$loops[1]] as $expression) {
        // What is left without strings, filters, tests, map keys and .properties are the variables it reads.
        $bare = preg_replace('/(["\']).*?(?<!\\\\)\1/s', '""', $expression) ?? $expression;
        $bare = preg_replace(['/\|\s*\w+/', '/\bis\s+(?:not\s+)?\w+/', '/\b\w+\s*:(?!:)/', '/\.\s*\w+/'], ' ', $bare) ?? $bare;
        preg_match_all('/(?<![\w.])[a-z_]\w*/i', $bare, $names);
        $reads = array_diff($names[0], ['true', 'false', 'null', 'none', 'and', 'or', 'not', 'in']);
        foreach ($reads as $read) {
            if ($read !== $variable && ! isSiteData($read, $code, $seen)) {
                return false;
            }
            $onlyItself = $onlyItself && $read === $variable;
        }
        if ($reads === []) {
            $onlyItself = false; // a literal
        }
    }

    return ! $onlyItself;
}

function hasSchemeCheck(string $code, string $fieldPath): bool
{
    $quoted = preg_quote($fieldPath, '/');

    return preg_match('/' . $quoted . '(\|[a-z_]+(\([^)]*\))?)*\s+(matches|starts\s+with)\s/i', $code) === 1;
}

/**
 * @param array<mixed> $definitions
 * @param array<string, array{html: bool, plain: bool}> $fields
 */
function collectFields(array $definitions, array &$fields): void
{
    foreach ($definitions as $name => $definition) {
        if (! is_array($definition)) {
            continue;
        }
        $type = (string) ($definition['type'] ?? 'text');
        if (in_array($type, HTML_TYPES, true)) {
            $plain = in_array($type, ['text', 'textarea'], true) && ($definition['allow_html'] ?? null) === false;
            $key = strtolower((string) $name);
            $fields[$key] ??= ['html' => false, 'plain' => false];
            $fields[$key][$plain ? 'plain' : 'html'] = true;
        }
        if (is_array($definition['fields'] ?? null)) {
            collectFields($definition['fields'], $fields);
        }
    }
}

/** @return array<mixed> */
function parseYaml(string $file): array
{
    foreach (['vendor/autoload.php', __DIR__ . '/../../../../../autoload.php'] as $autoload) {
        if (is_file($autoload)) {
            require_once $autoload;
            break;
        }
    }
    if (class_exists(\Symfony\Component\Yaml\Yaml::class)) {
        $data = \Symfony\Component\Yaml\Yaml::parseFile($file, \Symfony\Component\Yaml\Yaml::PARSE_CUSTOM_TAGS);

        return is_array($data) ? $data : [];
    }
    if (function_exists('yaml_parse_file')) {
        $data = yaml_parse_file($file);

        return is_array($data) ? $data : [];
    }
    fwrite(STDERR, "WARN symfony/yaml not found (run composer install): field names not checked\n");

    return [];
}
