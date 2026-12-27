<?php

declare(strict_types=1);

namespace App;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Lets only the site's own locales through to Bolt.
 *
 * Bolt's LocaleSubscriber takes any `?_locale=` value as the request's locale, and the search route
 * accepts any `/{_locale}/search`. The value reaches cache keys and links: `/search?_locale=/x`
 * answers 500 (the menu's cache key must not contain "/"), and every invented locale adds
 * its own copies of the cached menu and fragments.
 *
 * An unknown `?_locale=` is dropped, so the page renders in its own locale; an unknown locale in
 * the path is a 404. Remove the class once a bolt/core release validates the locale itself.
 */
final class LocaleGuardSubscriber implements EventSubscriberInterface
{
    public function __construct(
        #[Autowire('%app_locales%')]
        private readonly string $appLocales, // e.g. "cs|en"
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // After the router (32) has set the route's _locale, before Bolt's LocaleSubscriber (20).
        return [
            KernelEvents::REQUEST => ['onRequest', 25],
        ];
    }

    /**
     * Also runs on sub-requests: the error page is one, and it keeps the query string.
     */
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $locales = explode('|', $this->appLocales);

        // all() instead of get(): ?_locale[]=x is an array.
        if ($request->query->has('_locale') && ! in_array($request->query->all()['_locale'], $locales, true)) {
            $request->query->remove('_locale');
        }

        $locale = $request->attributes->get('_locale');
        if ($locale !== null && ! in_array($locale, $locales, true)) {
            throw new NotFoundHttpException('Unknown locale in the URL.');
        }
    }
}
