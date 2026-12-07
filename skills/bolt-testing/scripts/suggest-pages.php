<?php

declare(strict_types=1);

/*
 * bolt-testing: prints a starting point for tests/Smoke/smoke-pages.yaml — the pages of the sitemap (and the 404
 * page) with their current <title> and first <h1> — from the site in production mode (tests/Smoke/ProductionServer,
 * the same server the smoke test starts) or SMOKE_BASE_URL.
 *
 * Usage (project root, after scaffold.sh):  php vendor/tomvondracek/bolt-skills/skills/bolt-testing/scripts/suggest-pages.php [limit]
 *
 * Review the result before saving it: keep texts that say what the page is (its heading, the site name), drop
 * texts an editor rephrases (a news title, a date), add `contains:` for what must never disappear (a phone number,
 * an e-mail address). The output is a suggestion: an expectation copied from the current page only proves that the
 * page has not changed.
 */

$project = getcwd();
if (! is_file($project . '/vendor/autoload.php') || ! is_file($project . '/tests/Smoke/ProductionServer.php')) {
    fwrite(STDERR, "Run from the project root after scaffold.sh (vendor/autoload.php and tests/Smoke/ProductionServer.php needed).\n");
    exit(1);
}
require $project . '/vendor/autoload.php';
require_once $project . '/tests/Smoke/ProductionServer.php';

$limit = (int) ($argv[1] ?? 30);
$base = \App\Tests\Smoke\ProductionServer::baseUrl();

/** @return array{int, string} */
$get = static function (string $path) use ($base): array {
    $context = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'timeout' => 60]]);
    $body = @file_get_contents($base . $path, false, $context);
    $status = preg_match('#^HTTP/\S+\s+(\d{3})#', (http_get_last_response_headers() ?? [''])[0] ?? '', $m) === 1 ? (int) $m[1] : 0;

    return [$status, is_string($body) ? $body : ''];
};

$paths = ['/' => true];
$queue = ['/sitemap.xml'];
while ($queue !== [] && count($paths) < $limit) {
    [, $xml] = $get(array_shift($queue));
    $document = @simplexml_load_string($xml);
    if ($document === false) {
        continue;
    }
    foreach ($document->children() as $entry) {
        $path = (string) parse_url(trim((string) $entry->loc), PHP_URL_PATH);
        if ($path === '' || ! str_starts_with($path, '/')) {
            continue;
        }
        $document->getName() === 'sitemapindex' ? $queue[] = $path : $paths[$path] = true;
        if (count($paths) >= $limit) {
            break;
        }
    }
}

$yaml = static fn (string $value): string => "'" . str_replace("'", "''", $value) . "'";
$text = static function (?\Dom\Node $node): string {
    return trim((string) preg_replace('/\s+/u', ' ', (string) $node?->textContent));
};

echo "pages:\n";
foreach (array_keys($paths) as $path) {
    [$status, $html] = $get($path);
    $line = '  - { path: ' . $path;
    if ($status !== 200) {
        $line .= ', status: ' . $status;
    }
    if ($html !== '' && $status === 200) {
        $dom = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $title = $text($dom->querySelector('title'));
        $h1 = $text($dom->querySelector('h1'));
        if ($title !== '') {
            $line .= ', title: ' . $yaml($title);
        }
        if ($h1 !== '') {
            $line .= ', h1: ' . $yaml($h1);
        }
    }
    echo $line . " }\n";
}
[$status] = $get('/this-page-does-not-exist-' . bin2hex(random_bytes(3)));
echo "  - { path: /this-page-does-not-exist, status: {$status} }\n";
echo "\nsitemap_limit: 200\n";
