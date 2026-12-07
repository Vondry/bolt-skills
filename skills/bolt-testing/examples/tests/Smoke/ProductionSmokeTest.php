<?php

declare(strict_types=1);

namespace App\Tests\Smoke;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The site in production mode answers every page as expected (bolt-testing).
 *
 * Runs the real site — APP_ENV=prod, debug off, the production cache, copies of the real databases — through HTTP,
 * as a visitor would (ProductionServer), or the site at SMOKE_BASE_URL after an upload. Catches what tests in the
 * test kernel cannot: a page that fails only with the production container or cache, debug output, a missing built
 * asset, a broken template on real content.
 *
 *   make smoke                                           local, production mode
 *   SMOKE_BASE_URL=https://www.example.cz make smoke     a running site (staging, production after an upload)
 *
 * What to expect from each page is in smoke-pages.yaml; every page of the sitemap is opened as well.
 *
 * @phpstan-type Page array{path: string, status?: int, title?: string, h1?: string, redirect?: string, contains?: list<string>}
 */
#[CoversNothing]
final class ProductionSmokeTest extends TestCase
{
    private const USER_AGENT = 'bolt-smoke-test/1.0 (bot; +https://github.com/tomvondracek/bolt-skills)';

    /**
     * Text that only appears on a page when PHP or Twig failed, or when debug output leaked into production.
     */
    private const ERROR_MARKERS = [
        'Stack trace:', 'Fatal error', '<b>Warning</b>:', '<b>Notice</b>:', '<b>Deprecated</b>:', 'Uncaught ',
        'An exception has been thrown during the rendering', 'sf-toolbar', 'Symfony Profiler', '[DOPLNIT]',
    ];

    protected function setUp(): void
    {
        $reason = ProductionServer::unavailable();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
    }

    public function testRunsInProductionMode(): void
    {
        $response = self::get('/');

        self::assertSame(200, $response['status'], 'The homepage must answer 200.');
        self::assertArrayNotHasKey('x-debug-token', $response['headers'], 'Debug is on: the response carries X-Debug-Token.');
        self::assertStringNotContainsString('sf-toolbar', $response['body'], 'Debug is on: the page has the web debug toolbar.');
    }

    /**
     * @param Page $page
     */
    #[DataProvider('pages')]
    public function testPage(array $page): void
    {
        $response = self::get($page['path']);
        $expected = $page['status'] ?? (isset($page['redirect']) ? 301 : 200);

        self::assertSame($expected, $response['status'], "{$page['path']} answered {$response['status']}, expected {$expected}.");

        if (isset($page['redirect'])) {
            $location = $response['headers']['location'] ?? '';
            self::assertSame($page['redirect'], self::sameSitePath($location), "{$page['path']} redirects to \"{$location}\".");

            return;
        }

        if (! self::isHtml($response) || ($response['status'] >= 300 && $response['status'] < 400)) {
            return;
        }
        $problems = self::problems($page['path'], $response);
        $document = self::document($response['body']);
        $title = self::text($document?->querySelector('title'));
        if (isset($page['title']) && ! str_contains($title, $page['title'])) {
            $problems[] = "{$page['path']}: <title> \"{$title}\" does not contain \"{$page['title']}\"";
        }
        if (isset($page['h1'])) {
            $h1 = self::text($document?->querySelector('h1'));
            if (! str_contains($h1, $page['h1'])) {
                $problems[] = "{$page['path']}: <h1> \"{$h1}\" does not contain \"{$page['h1']}\"";
            }
        }
        foreach ($page['contains'] ?? [] as $text) {
            if (! str_contains(self::text($document?->body), $text)) {
                $problems[] = "{$page['path']}: the page does not show \"{$text}\"";
            }
        }

        self::assertSame([], $problems, implode("\n", $problems));
    }

    /**
     * Every page of the sitemap answers 200 with a title and without error output.
     */
    public function testSitemapPages(): void
    {
        $limit = self::config()['sitemap_limit'];
        if ($limit === 0) {
            self::markTestSkipped('sitemap_limit: 0 in smoke-pages.yaml');
        }

        $paths = self::sitemapPaths('/sitemap.xml', $limit);
        self::assertNotSame([], $paths, '/sitemap.xml lists no page of this site.');

        $problems = [];
        foreach ($paths as $path) {
            $response = self::get($path);
            if ($response['status'] !== 200) {
                $problems[] = "{$path}: answered {$response['status']}";
                continue;
            }
            if (self::isHtml($response)) {
                $problems = [...$problems, ...self::problems($path, $response)];
            }
        }

        self::assertSame([], $problems, count($problems) . " problem(s) on the sitemap's pages:\n" . implode("\n", $problems));
    }

    /**
     * Every link of the homepage to this site (menus, footer, buttons) leads somewhere: 2xx, or a redirect.
     */
    public function testHomepageLinksWork(): void
    {
        $document = self::document(self::get('/')['body']);
        self::assertNotNull($document);
        $hosts = self::ownHosts($document);

        $paths = [];
        foreach ($document->querySelectorAll('a[href]') as $link) {
            $href = (string) $link->getAttribute('href');
            $host = parse_url($href, PHP_URL_HOST);
            if (is_string($host) && ! in_array($host, $hosts, true)) {
                continue;
            }
            $path = self::sameSitePath((string) preg_replace('/#.*$/', '', $href));
            if ($path !== null && $path !== '' && ! preg_match('#^/(bolt|_)#', $path)) {
                $paths[$path] = true;
            }
        }

        $broken = [];
        foreach (array_keys($paths) as $path) {
            $status = self::get($path)['status'];
            if ($status < 200 || $status >= 400) {
                $broken[] = "{$path}: answered {$status}";
            }
        }

        self::assertSame([], $broken, "Links on the homepage that lead nowhere (menu.yaml, footer, buttons):\n" . implode("\n", $broken));
    }

    /**
     * The stylesheets, scripts, preloaded files and icons the homepage links from this site exist.
     */
    public function testHomepageAssetsExist(): void
    {
        $document = self::document(self::get('/')['body']);
        self::assertNotNull($document);

        $hosts = self::ownHosts($document);

        $urls = [];
        foreach ($document->querySelectorAll('link[rel~="stylesheet"][href], link[rel~="preload"][href], link[rel~="icon"][href], script[src]') as $element) {
            $url = (string) ($element->getAttribute('href') ?? $element->getAttribute('src'));
            $host = parse_url($url, PHP_URL_HOST);
            if (is_string($host) && ! in_array($host, $hosts, true)) {
                continue; // a third party's script or font: not this site's build
            }
            $path = self::sameSitePath($url);
            if ($path !== null) {
                $urls[$path] = true;
            }
        }
        self::assertNotSame([], $urls, 'The homepage links no stylesheet or script of its own.');

        $missing = [];
        foreach (array_keys($urls) as $path) {
            $response = self::get($path);
            if ($response['status'] !== 200 || $response['body'] === '') {
                $missing[] = "{$path}: answered {$response['status']}" . ($response['body'] === '' ? ' (empty)' : '');
            }
        }

        self::assertSame([], $missing, "Assets the homepage links are missing (build the theme? npm run prod):\n" . implode("\n", $missing));
    }

    /**
     * The site's own hosts: the one under test and the canonical one (absolute URLs of the site's pages and assets).
     *
     * @return list<string>
     */
    private static function ownHosts(\Dom\HTMLDocument $document): array
    {
        $hosts = [(string) parse_url(ProductionServer::baseUrl(), PHP_URL_HOST)];
        $canonical = $document->querySelector('link[rel="canonical"]')?->getAttribute('href');
        if (is_string($canonical) && is_string(parse_url($canonical, PHP_URL_HOST))) {
            $hosts[] = (string) parse_url($canonical, PHP_URL_HOST);
        }

        return $hosts;
    }

    /**
     * @return iterable<string, array{Page}>
     */
    public static function pages(): iterable
    {
        foreach (self::config()['pages'] as $page) {
            yield $page['path'] => [$page];
        }
    }

    /**
     * smoke-pages.yaml, checked: a typo in a key fails instead of being ignored.
     *
     * @return array{pages: list<Page>, sitemap_limit: int}
     */
    private static function config(): array
    {
        $config = Yaml::parseFile(__DIR__ . '/smoke-pages.yaml');
        if (! is_array($config)) {
            throw new \UnexpectedValueException('smoke-pages.yaml must be a map with "pages".');
        }
        $pages = [];
        foreach (is_array($config['pages'] ?? null) ? $config['pages'] : [] as $index => $entry) {
            if (! is_array($entry) || ! is_string($entry['path'] ?? null) || ! str_starts_with($entry['path'], '/')) {
                throw new \UnexpectedValueException("smoke-pages.yaml pages[{$index}]: path must start with /.");
            }
            $unknown = array_diff(array_keys($entry), ['path', 'status', 'title', 'h1', 'contains', 'redirect']);
            if ($unknown !== []) {
                throw new \UnexpectedValueException("smoke-pages.yaml {$entry['path']}: unknown key " . implode(', ', $unknown));
            }
            $page = ['path' => $entry['path']];
            if (is_int($entry['status'] ?? null)) {
                $page['status'] = $entry['status'];
            }
            foreach (['title', 'h1', 'redirect'] as $key) {
                if (is_string($entry[$key] ?? null)) {
                    $page[$key] = $entry[$key];
                }
            }
            if (is_array($entry['contains'] ?? null)) {
                $page['contains'] = array_values(array_map(strval(...), array_filter($entry['contains'], is_scalar(...))));
            }
            $pages[] = $page;
        }

        return ['pages' => $pages, 'sitemap_limit' => is_int($config['sitemap_limit'] ?? null) ? $config['sitemap_limit'] : 200];
    }

    /**
     * @param array{status: int, headers: array<string, string>, body: string} $response
     *
     * @return list<string>
     */
    private static function problems(string $path, array $response): array
    {
        $problems = [];
        foreach (self::ERROR_MARKERS as $marker) {
            if (str_contains($response['body'], $marker)) {
                $problems[] = "{$path}: the page contains \"{$marker}\"";
            }
        }
        $document = self::document($response['body']);
        if (self::text($document?->querySelector('title')) === '') {
            $problems[] = "{$path}: no <title>";
        }
        if (trim((string) $document?->documentElement?->getAttribute('lang')) === '') {
            $problems[] = "{$path}: <html> without lang";
        }

        return $problems;
    }

    /**
     * Same-site paths listed by a sitemap or sitemap index (only paths are followed, never another host).
     *
     * @return list<string>
     */
    private static function sitemapPaths(string $path, int $limit, int $depth = 0): array
    {
        $response = self::get($path);
        if ($response['status'] !== 200 || $depth > 2) {
            return [];
        }
        $xml = @simplexml_load_string($response['body']);
        if ($xml === false) {
            return [];
        }
        $paths = [];
        $isIndex = $xml->getName() === 'sitemapindex';
        foreach ($xml->children() as $entry) {
            $location = self::sameSitePath(trim((string) $entry->loc));
            if ($location === null) {
                continue;
            }
            $found = $isIndex ? self::sitemapPaths($location, $limit - count($paths), $depth + 1) : [$location];
            foreach ($found as $page) {
                $paths[$page] = true;
                if (count($paths) >= $limit) {
                    break 2;
                }
            }
        }

        return array_keys($paths);
    }

    /**
     * The path and query of a URL of this site; null for other hosts and non-http URLs.
     */
    private static function sameSitePath(string $url): ?string
    {
        if ($url === '' || str_starts_with($url, '//') || str_starts_with($url, 'data:')) {
            return null;
        }
        // parse_url() replaces some bytes of UTF-8 characters (the × in Bolt's thumbnail URLs): encode them first
        $url = (string) preg_replace_callback('/[^\x21-\x7E]/', static fn (array $m): string => rawurlencode($m[0]), $url);
        $parts = parse_url($url);
        if ($parts === false || (isset($parts['scheme']) && ! in_array($parts['scheme'], ['http', 'https'], true))) {
            return null;
        }
        // An absolute URL of the canonical host (sitemaps) is followed on the site under test, by its path only.
        $path = $parts['path'] ?? '/';
        if (! str_starts_with($path, '/')) {
            return null;
        }

        return $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    /**
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private static function get(string $path): array
    {
        $context = stream_context_create([
            'http' => ['ignore_errors' => true, 'follow_location' => 0, 'timeout' => 60, 'header' => 'User-Agent: ' . self::USER_AGENT . "\r\nAccept: text/html,*/*\r\n"],
            'ssl' => ['verify_peer' => true],
        ]);
        // HTTP needs non-ASCII characters percent-encoded (paths from smoke-pages.yaml may carry them)
        $path = (string) preg_replace_callback('/[^\x21-\x7E]/', static fn (array $m): string => rawurlencode($m[0]), $path);
        $body = @file_get_contents(ProductionServer::baseUrl() . $path, false, $context);
        $raw = http_get_last_response_headers() ?? [];

        $status = 0;
        $headers = [];
        foreach ($raw as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m) === 1) {
                $status = (int) $m[1];
                $headers = [];
            } elseif (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[mb_strtolower(trim($name))] = trim($value);
            }
        }

        return ['status' => $status, 'headers' => $headers, 'body' => is_string($body) ? $body : ''];
    }

    /**
     * @param array{status: int, headers: array<string, string>, body: string} $response
     */
    private static function isHtml(array $response): bool
    {
        return str_contains($response['headers']['content-type'] ?? '', 'text/html');
    }

    private static function document(string $html): ?\Dom\HTMLDocument
    {
        return $html === '' ? null : \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
    }

    private static function text(?\Dom\Node $node): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $node?->textContent));
    }
}
