<?php

declare(strict_types=1);

namespace App;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Lets only the site's own locales through to Bolt, and keeps the locale out of the session.
 *
 * Bolt's LocaleSubscriber takes any `?_locale=` value as the request's locale, and the search route
 * accepts any `/{_locale}/search`. The value reaches cache keys and links: `/search?_locale=/x`
 * answers 500 (the menu's cache key must not contain "/"), and every invented locale adds
 * its own copies of the cached menu and fragments.
 *
 * An unknown `?_locale=` is dropped, so the page renders in its own locale; an unknown locale in
 * the path is a 404.
 *
 * Bolt also writes the locale of the URL into the session, on every /en/… page, and never reads it
 * back. That alone would give every visitor of a translated page a PHPSESSID cookie that nothing
 * needs, so it could not count as strictly necessary (§ 89/3 ZEK). It is removed before the
 * response leaves; Symfony sends no cookie for an empty session.
 *
 * Remove the class once a bolt/core release validates the locale and stops storing it.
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
            // Before Symfony saves the session and decides about its cookie (-1000).
            KernelEvents::RESPONSE => ['onResponse', 0],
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

    /**
     * `_backend_locale`, the language of the admin, is a different key and stays.
     */
    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        // Looking into the session counts as using it, and Symfony makes such a response private. A public one stays
        // public: Bolt has written no locale when the URL has none.
        if ($event->getResponse()->headers->hasCacheControlDirective('public')
            && ! $request->attributes->has('_locale') && ! $request->query->has('_locale')) {
            return;
        }
        // true: a session nobody has opened is not started just to look into it.
        if (! $request->hasSession(true)) {
            return;
        }
        $session = $request->getSession();
        if ($session->isStarted() && $session->has('_locale')) {
            $session->remove('_locale');
        }
    }
}
