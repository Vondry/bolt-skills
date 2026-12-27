<?php

declare(strict_types=1);

namespace App;

use Bolt\Configuration\Config;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Keeps `/thumbs/<width>×<height>/<file>` from filling the disk (bolt-asset-caching).
 *
 * Bolt renders any size anybody asks for and keeps every result in var/cache/thumbnails/<file>/: a loop
 * over /thumbs/1x1/, /thumbs/1x2/ … writes a new file with each request, and one huge size
 * ties up memory and a PHP worker. Templates and the admin need a handful of sizes per image, so
 *
 *  - a width or height above $maxSize is lowered to it;
 *  - after the response, only the newest $maxVariants files of the image are kept. No request is refused:
 *    a size that was removed is rendered again when somebody needs it.
 *
 * Other limits, in config/services.yaml:  App\ThumbnailGuardSubscriber: { arguments: { $maxVariants: 80 } }
 */
final class ThumbnailGuardSubscriber implements EventSubscriberInterface
{
    private const ROUTE = 'thumbnail';

    public function __construct(
        private readonly Config $config,
        private readonly int $maxSize = 3000,
        private readonly int $maxVariants = 40,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // After the router (32) has set the route parameters.
            KernelEvents::REQUEST => ['onRequest', 16],
            KernelEvents::TERMINATE => ['onTerminate', 0],
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $parameters = $request->attributes->get('paramString');
        if (! $this->isThumbnail($request) || ! is_string($parameters)) {
            return;
        }

        // "1200x800", "1200×800×crop": the first two numbers, as Bolt's ImageController reads them.
        $request->attributes->set('paramString', (string) preg_replace_callback(
            '/^(\d+)(x|×)(\d+)/iu',
            fn (array $match): string => $this->limit($match[1]) . $match[2] . $this->limit($match[3]),
            $parameters,
        ));
    }

    public function onTerminate(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        $file = $request->attributes->get('filename');
        if (! $this->isThumbnail($request) || ! is_string($file)) {
            return;
        }
        // Bolt also accepts the folder as ?path=.
        $path = $request->query->all()['path'] ?? '';
        $file = is_string($path) && $path !== '' ? $path . '/' . $file : $file;

        $cache = realpath($this->config->getPath('cache', true, 'thumbnails'));
        $folder = $cache === false ? false : realpath($cache . '/' . $file);
        if ($cache === false || $folder === false || ! is_dir($folder) || ! str_starts_with($folder, $cache . DIRECTORY_SEPARATOR)) {
            return;
        }

        $variants = [];
        foreach (scandir($folder) ?: [] as $name) {
            $variant = $folder . DIRECTORY_SEPARATOR . $name;
            if (is_file($variant)) {
                $variants[$variant] = (int) @filemtime($variant);
            }
        }
        arsort($variants);
        foreach (array_keys(array_slice($variants, $this->maxVariants, null, true)) as $variant) {
            @unlink($variant);
        }
    }

    private function isThumbnail(Request $request): bool
    {
        return $request->attributes->get('_route') === self::ROUTE;
    }

    /**
     * Compared as text length first: a number of twenty digits does not fit an integer.
     */
    private function limit(string $size): string
    {
        $size = mb_ltrim($size, '0');

        return mb_strlen($size) > 9 || (int) $size > $this->maxSize ? (string) $this->maxSize : ($size === '' ? '0' : $size);
    }
}
