<?php

namespace Hgabka\HttpCacheBundle\EventListener;

use Hgabka\HttpCacheBundle\Attribute\HttpCache;
use ReflectionClass;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

use function is_int;
use function is_object;
use function is_string;

/**
 * Makes a response public if the page asks for it and nothing in it belongs to one visitor.
 *
 * A page asks for it with the #[HttpCache] attribute on the page entity (CMS pages), or a route with
 * the "_http_cache" default (true, or the shared max age in seconds).
 */
final class CacheHeaderListener
{
    private const string HAS_FLASHES = '_http_cache_has_flashes';

    public function __construct(
        private readonly int $defaultSharedMaxAge,
        private readonly ?TokenStorageInterface $tokenStorage = null,
    ) {
    }

    /**
     * Flash messages are gone by the time of the response: they have to be noticed before the rendering.
     */
    #[AsEventListener(event: KernelEvents::CONTROLLER)]
    public function onKernelController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || null === $this->getSharedMaxAge($request) || !$request->hasPreviousSession()) {
            return;
        }

        $session = $request->getSession();
        if (method_exists($session, 'getFlashBag') && [] !== $session->getFlashBag()->peekAll()) {
            $request->attributes->set(self::HAS_FLASHES, true);
        }
    }

    // before the session listener (-1000), which would make the response private
    #[AsEventListener(event: KernelEvents::RESPONSE, priority: -900)]
    public function onKernelResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();

        if (!$event->isMainRequest() || !$request->isMethodCacheable() || 200 !== $response->getStatusCode()) {
            return;
        }

        $sharedMaxAge = $this->getSharedMaxAge($request);
        if (null === $sharedMaxAge
            || $response->headers->hasCacheControlDirective('no-store')
            || $request->attributes->has(self::HAS_FLASHES)
            // a logged in user may see more (e.g. restricted menu items)
            || null !== $this->tokenStorage?->getToken()
            || $this->hasSessionCsrfToken($request)
        ) {
            return;
        }

        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');
        $response->headers->removeCacheControlDirective('private');
        $response->setPublic();
        $response->setSharedMaxAge($sharedMaxAge);
        // the browser always asks again, so a purge is visible at once
        $response->setMaxAge(0);
    }

    private function getSharedMaxAge(Request $request): ?int
    {
        if ($request->attributes->getBoolean('preview')) {
            return null;
        }

        $routeSetting = $request->attributes->get('_http_cache');
        if (is_int($routeSetting)) {
            return $routeSetting;
        }
        if (true === $routeSetting) {
            return $this->defaultSharedMaxAge;
        }

        $attribute = $this->getPageAttribute($request);

        return null === $attribute ? null : $attribute->sharedMaxAge ?? $this->defaultSharedMaxAge;
    }

    private function getPageAttribute(Request $request): ?HttpCache
    {
        // the node bundle is not a dependency: any "node translation" with a node will do
        $translation = $request->attributes->get('_nodeTranslation');
        if (!is_object($translation) || !method_exists($translation, 'getNode')) {
            return null;
        }

        $class = $translation->getNode()?->getRefEntityName();
        if (!is_string($class) || !class_exists($class)) {
            return null;
        }

        for ($reflection = new ReflectionClass($class); false !== $reflection; $reflection = $reflection->getParentClass()) {
            $attributes = $reflection->getAttributes(HttpCache::class);
            if ([] !== $attributes) {
                return $attributes[0]->newInstance();
            }
        }

        return null;
    }

    /**
     * A CSRF token kept in the session belongs to one visitor (stateless tokens do not get there).
     */
    private function hasSessionCsrfToken(Request $request): bool
    {
        if (!$request->hasSession() || !$request->getSession()->isStarted()) {
            return false;
        }

        foreach (array_keys($request->getSession()->all()) as $key) {
            if (str_starts_with((string) $key, '_csrf/')) {
                return true;
            }
        }

        return false;
    }
}
