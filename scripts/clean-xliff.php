<?php

declare(strict_types=1);

/*
 * Remove the translation units php-translation's `auto_add_missing_translations` wrote into a
 * project's catalogs.
 *
 * Usage:
 *   php vendor/tomvondracek/bolt-skills/scripts/clean-xliff.php [--dry-run] [translations/]
 *
 * With the option on (Bolt's stock config/packages/translation.yaml), every text that passes
 * through the translator without a translation — admin flash messages, form labels, Bolt's own
 * strings, values an editor typed — is stored at the end of the request as a new unit of
 * translations/<domain>.<locale>.xlf. Symfony only reports such "missing" messages where the
 * profiler runs, so it happens in dev and in functional tests, and the units get committed.
 *
 * Such a unit stores what the translator returned: the id itself (target = source), or the id with
 * its placeholders already filled in ("Limit the length to %s characters" → "… to 255 characters").
 * The first changes nothing on the page and only hides the text from a later real translation; the
 * second freezes one request's values into every later one. This script removes both, except when
 * another catalog in the same folder translates the same key differently (a fallback locale): there
 * an identical unit keeps the page in its own language, so it is kept and listed.
 *
 * - Without arguments it cleans translations/ of the current directory.
 * - --dry-run lists what would be removed and changes nothing; the exit code is 1 when anything
 *   would be removed (for verify scripts and CI).
 * - Only XLIFF 2.0 catalogs (Bolt's format). Unit ids, order and formatting of the rest are kept.
 */

const XLIFF_NS = 'urn:oasis:names:tc:xliff:document:2.0';

$dryRun = false;
$paths = [];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--dry-run') {
        $dryRun = true;
    } elseif ($arg === '-h' || $arg === '--help') {
        fwrite(STDOUT, "Usage: php clean-xliff.php [--dry-run] [translations-dir|catalog.xlf ...]\n");
        exit(0);
    } else {
        $paths[] = $arg;
    }
}
if ($paths === []) {
    $paths[] = 'translations';
}

$files = [];
foreach ($paths as $path) {
    if (is_dir($path)) {
        foreach (glob(rtrim($path, '/') . '/*.xlf') ?: [] as $file) {
            $files[] = $file;
        }
    } elseif (is_file($path)) {
        $files[] = $path;
    } else {
        fwrite(STDERR, "Not found: {$path}\n");
        exit(2);
    }
}
sort($files);

/** @var array<string, DOMDocument> $docs */
$docs = [];
foreach ($files as $file) {
    $doc = new DOMDocument();
    $doc->preserveWhiteSpace = true;
    if (! @$doc->load($file)) {
        fwrite(STDERR, "Cannot parse XML: {$file}\n");
        exit(2);
    }
    if ($doc->documentElement?->namespaceURI !== XLIFF_NS) {
        echo "skip  {$file} (not XLIFF 2.0)\n";
        continue;
    }
    $docs[$file] = $doc;
}

// Keys translated to something else than their source, per domain and file: an identical unit of
// the same key elsewhere may be what stops the fallback locale's text from showing.
$translated = [];
foreach ($docs as $file => $doc) {
    foreach (units($doc) as $unit) {
        [$identical, $key] = inspect($unit);
        if (! $identical && $key !== '') {
            $translated[domainOf($file)][$key][] = basename($file);
        }
    }
}

$removed = 0;
$kept = 0;
foreach ($docs as $file => $doc) {
    $count = 0;
    foreach (units($doc) as $unit) {
        [$identical, $key] = inspect($unit);
        if (! $identical) {
            continue;
        }
        $elsewhere = array_values(array_diff($translated[domainOf($file)][$key] ?? [], [basename($file)]));
        if ($elsewhere !== []) {
            echo "keep  {$file}: \"" . short($key) . '" (translated in ' . implode(', ', $elsewhere) . ")\n";
            ++$kept;
            continue;
        }
        echo ($dryRun ? 'would remove' : 'remove') . "  {$file}: \"" . short($key) . "\"\n";
        if (! $dryRun) {
            $previous = $unit->previousSibling;
            if ($previous instanceof DOMText && trim($previous->data) === '') {
                $previous->parentNode?->removeChild($previous);
            }
            $unit->parentNode?->removeChild($unit);
        }
        ++$count;
    }
    if ($count > 0 && ! $dryRun) {
        $doc->save($file);
    }
    $removed += $count;
}

echo sprintf(
    "%s %d auto-added unit(s) in %d catalog(s)%s.\n",
    $dryRun ? 'Found' : 'Removed',
    $removed,
    count($docs),
    $kept > 0 ? ", kept {$kept} identical unit(s) translated in another catalog" : '',
);

exit($dryRun && $removed > 0 ? 1 : 0);

/** @return list<DOMElement> */
function units(DOMDocument $doc): array
{
    $list = [];
    foreach ($doc->getElementsByTagNameNS(XLIFF_NS, 'unit') as $unit) {
        $list[] = $unit;
    }

    return $list;
}

/**
 * Whether every segment's target is its source (or the source with placeholders filled in), and
 * the unit's key (name, else source).
 *
 * @return array{bool, string}
 */
function inspect(DOMElement $unit): array
{
    $segments = $unit->getElementsByTagNameNS(XLIFF_NS, 'segment');
    $identical = $segments->length > 0;
    $firstSource = '';
    foreach ($segments as $segment) {
        $source = $segment->getElementsByTagNameNS(XLIFF_NS, 'source')->item(0);
        $target = $segment->getElementsByTagNameNS(XLIFF_NS, 'target')->item(0);
        $sourceText = $source !== null ? normalise($source->textContent) : '';
        $firstSource = $firstSource === '' ? $sourceText : $firstSource;
        if ($target === null || $sourceText === '' || ! sameOrFilled($sourceText, normalise($target->textContent))) {
            $identical = false;
        }
    }
    $key = $unit->hasAttribute('name') ? $unit->getAttribute('name') : $firstSource;

    return [$identical, $key];
}

/**
 * The target is the source, or the source with each placeholder (%name%, %s, %d, {name}) replaced
 * by some value — what the translator returns for an id it does not know.
 */
function sameOrFilled(string $source, string $target): bool
{
    if ($target === $source) {
        return true;
    }
    $placeholder = '/%[A-Za-z0-9_.-]+%|%[sd]|\{\{?\s*[A-Za-z0-9_.-]+\s*\}?\}/';
    $parts = preg_split($placeholder, $source);
    if ($parts === false || count($parts) < 2) {
        return false;
    }
    $pattern = '/^' . implode('.+?', array_map(static fn (string $part): string => preg_quote($part, '/'), $parts)) . '$/su';

    return preg_match($pattern, $target) === 1;
}

function normalise(string $text): string
{
    return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
}

function domainOf(string $file): string
{
    // messages.cs.xlf, messages+intl-icu.cs.xlf → messages
    return preg_replace('/(\+intl-icu)?\.[A-Za-z_]+\.xlf$/', '', basename($file)) ?? basename($file);
}

function short(string $text): string
{
    return mb_strlen($text) > 70 ? mb_substr($text, 0, 67) . '…' : $text;
}
