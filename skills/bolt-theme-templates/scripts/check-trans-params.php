<?php

declare(strict_types=1);

/*
 * bolt-theme-templates: parameters of printed translations (verify.sh step 13).
 *
 * Bolt registers __() as HTML-safe: its result is printed without escaping, and so are the values
 * it puts into the text. `{{ __('cookie.recipients', { '%providers%': names }) }}` prints `names`
 * raw — a record field or a theme.yaml value with markup becomes markup on the page (stored XSS
 * when editors fill it). Every parameter of a __() that is printed directly therefore goes
 * through |e:
 *
 *     {{ __('legal.adr', { '%body%': adr_name|e }) }}
 *
 * Accepted without |e: |e / |escape; numbers (literals, |length, |number_format, .nbResults, |round,
 * |abs, loop.index …, arithmetic such as `key + 1`); dates (|date, |localdate); string literals without
 * markup; path() / url(); a nested __() whose own parameters pass; macro calls (`ui.date(value)` — a
 * macro's output is already escaped, |e would escape it twice). A __() assigned with `set` or passed
 * to an include / component is not printed here: the component's {{ … }} escapes it.
 *
 * Usage: php check-trans-params.php <theme dir>
 * Prints one line per unescaped parameter (file:line: parameter — expression) and exits 1.
 */

if ($argc < 2 || !is_dir($argv[1])) {
    fwrite(STDERR, "Usage: php check-trans-params.php <theme dir>\n");
    exit(2);
}

/** Index of the bracket that closes the one at $open, skipping quoted strings; -1 when unbalanced. */
function closing(string $s, int $open): int
{
    $pairs = ['(' => ')', '[' => ']', '{' => '}'];
    $stack = [];
    $quote = null;
    for ($i = $open, $n = strlen($s); $i < $n; ++$i) {
        $c = $s[$i];
        if ($quote !== null) {
            if ($c === '\\') {
                ++$i;
            } elseif ($c === $quote) {
                $quote = null;
            }
            continue;
        }
        if ($c === '"' || $c === "'") {
            $quote = $c;
        } elseif (isset($pairs[$c])) {
            $stack[] = $pairs[$c];
        } elseif ($stack !== [] && $c === end($stack)) {
            array_pop($stack);
            if ($stack === []) {
                return $i;
            }
        }
    }

    return -1;
}

/** @return list<string> top-level comma-separated parts */
function split_top(string $s): array
{
    $parts = [];
    $depth = 0;
    $quote = null;
    $start = 0;
    for ($i = 0, $n = strlen($s); $i < $n; ++$i) {
        $c = $s[$i];
        if ($quote !== null) {
            if ($c === '\\') {
                ++$i;
            } elseif ($c === $quote) {
                $quote = null;
            }
            continue;
        }
        if ($c === '"' || $c === "'") {
            $quote = $c;
        } elseif (str_contains('([{', $c)) {
            ++$depth;
        } elseif (str_contains(')]}', $c)) {
            --$depth;
        } elseif ($c === ',' && $depth === 0) {
            $parts[] = substr($s, $start, $i - $start);
            $start = $i + 1;
        }
    }
    $parts[] = substr($s, $start);

    return array_values(array_filter(array_map('trim', $parts), static fn (string $p): bool => $p !== ''));
}

function safe(string $expr): bool
{
    $expr = trim($expr);
    while (str_starts_with($expr, '(') && closing($expr, 0) === strlen($expr) - 1) {
        $expr = trim(substr($expr, 1, -1));
    }
    if (str_starts_with($expr, '__(') && closing($expr, 2) === strlen($expr) - 1) {
        // A nested translation: safe when its own parameters are.
        $args = split_top(substr($expr, 3, -1));
        if (count($args) < 2 || !str_starts_with($args[1], '{')) {
            return true;
        }
        foreach (split_top(substr($args[1], 1, -1)) as $entry) {
            if (preg_match('/^([\'"])%[^%]+%\1\s*:\s*(.+)$/s', $entry, $m) && !safe($m[2])) {
                return false;
            }
        }

        return true;
    }

    return preg_match('/\|\s*(e|escape)(\s*\(\s*[\'"]html[\'"]\s*\))?$/', $expr) === 1
        || preg_match('/^-?\d+(\.\d+)?$/', $expr) === 1
        || preg_match('/^\'[^\'<>&"]*\'$|^"[^"<>&#]*"$/', $expr) === 1
        || preg_match('/\|\s*(length|number_format|round|abs|format_file_size|date|localdate|format_date|format_datetime)(\s*\(.*\))?$/s', $expr) === 1
        || preg_match('/\.nbResults$|^loop\.(index0?|revindex0?|length)$/', $expr) === 1
        || preg_match('/^(path|url)\s*\(.*\)$/s', $expr) === 1
        // Arithmetic (`key + 1`, `ordered|length - cap`): the result is a number.
        || (preg_match('/\s[-+*\/%]\s/', $expr) === 1 && !str_contains($expr, '~') && preg_match('/[\'"?]/', $expr) !== 1)
        || preg_match('/^[a-z_][a-z0-9_]*\.[a-z_][a-z0-9_]*\s*\(.*\)$/is', $expr) === 1;
}

$issues = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($argv[1], FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    $path = $file->getPathname();
    if (!$file->isFile() || !str_ends_with($path, '.twig') || str_contains($path, '/node_modules/')) {
        continue;
    }
    // Comments are blanked (newlines kept, so line numbers stay right).
    $source = (string) preg_replace_callback('/\{#.*?#\}/s', static fn (array $m): string => preg_replace('/[^\n]/', ' ', $m[0]), (string) file_get_contents($path));

    // Only a __() that is the whole print statement: {{ __(…) }} / {{- __(…) -}}.
    preg_match_all('/\{\{-?\s*__\(/', $source, $matches, PREG_OFFSET_CAPTURE);
    foreach ($matches[0] as [$match, $offset]) {
        $open = $offset + strlen($match) - 1;
        $close = closing($source, $open);
        if ($close < 0 || preg_match('/^\s*-?\}\}/', substr($source, $close + 1, 4)) !== 1) {
            continue;
        }
        $args = split_top(substr($source, $open + 1, $close - $open - 1));
        if (count($args) < 2 || !str_starts_with($args[1], '{')) {
            continue;
        }
        $map = $args[1];
        $end = closing($map, 0);
        foreach (split_top(substr($map, 1, $end > 0 ? $end - 1 : strlen($map) - 1)) as $entry) {
            if (!preg_match('/^([\'"])(%[^%]+%)\1\s*:\s*(.+)$/s', $entry, $m) || safe($m[3])) {
                continue;
            }
            $line = substr_count($source, "\n", 0, $offset) + 1;
            $issues[] = sprintf('%s:%d: %s — %s (add |e)', $path, $line, $m[2], preg_replace('/\s+/', ' ', trim($m[3])));
        }
    }
}

foreach ($issues as $issue) {
    echo $issue, PHP_EOL;
}
exit($issues === [] ? 0 : 1);
