<?php

namespace Hgabka\HttpCacheBundle\Tests;

use Hgabka\HttpCacheBundle\Attribute\HttpCache;
use Hgabka\HttpCacheBundle\Csrf\TrackingTokenStorage;
use Hgabka\HttpCacheBundle\EventListener\CacheHeaderListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Csrf\TokenStorage\TokenStorageInterface as CsrfStorage;

#[CoversClass(CacheHeaderListener::class)]
class CacheHeaderListenerTest extends TestCase
{
    public function testPageWithTheAttributeIsPublic(): void
    {
        $response = $this->handle($this->pageRequest(CachedPage::class));

        $this->assertTrue($response->headers->hasCacheControlDirective('public'));
        $this->assertSame('120', $response->headers->getCacheControlDirective('s-maxage'));
        $this->assertSame('0', $response->headers->getCacheControlDirective('max-age'));
    }

    public function testAttributeIsInheritedAndUsesTheDefaultAge(): void
    {
        $response = $this->handle($this->pageRequest(InheritingPage::class));

        $this->assertSame('3600', $response->headers->getCacheControlDirective('s-maxage'));
    }

    public function testPageWithoutTheAttributeIsLeftAlone(): void
    {
        $this->assertNotPublic($this->handle($this->pageRequest(PlainPage::class)));
    }

    public function testTheMaxAgeCapShortensTheSharedMaxAge(): void
    {
        $request = $this->pageRequest(CachedPage::class);
        $request->attributes->set(CacheHeaderListener::MAX_AGE_CAP, 45);

        $response = $this->handle($request);

        $this->assertTrue($response->headers->hasCacheControlDirective('public'));
        $this->assertSame('45', $response->headers->getCacheControlDirective('s-maxage'));
    }

    public function testTheMaxAgeCapNeverExtendsTheSharedMaxAge(): void
    {
        $request = $this->pageRequest(CachedPage::class);
        $request->attributes->set(CacheHeaderListener::MAX_AGE_CAP, 86400);

        $this->assertSame('120', $this->handle($request)->headers->getCacheControlDirective('s-maxage'));
    }

    public function testAPageThatChangesRightNowIsNotCached(): void
    {
        $request = $this->pageRequest(CachedPage::class);
        $request->attributes->set(CacheHeaderListener::MAX_AGE_CAP, 0);

        $this->assertNotPublic($this->handle($request));
    }

    public function testPreviewIsLeftAlone(): void
    {
        $request = $this->pageRequest(CachedPage::class);
        $request->attributes->set('preview', true);

        $this->assertNotPublic($this->handle($request));
    }

    public function testLoggedInUserIsLeftAlone(): void
    {
        $storage = new TokenStorage();
        $storage->setToken(new UsernamePasswordToken(new InMemoryUser('u', 'p'), 'main'));

        $this->assertNotPublic($this->handle($this->pageRequest(CachedPage::class), $storage));
    }

    public function testErrorAndPostAreLeftAlone(): void
    {
        $this->assertNotPublic($this->handle($this->pageRequest(CachedPage::class), response: new Response('', 404)));

        $request = $this->pageRequest(CachedPage::class);
        $request->setMethod('POST');
        $this->assertNotPublic($this->handle($request));
    }

    public function testPendingFlashMessageIsNotCached(): void
    {
        $request = $this->pageRequest(CachedPage::class);
        $session = new Session(new MockArraySessionStorage());
        $session->getFlashBag()->add('success', 'saved');
        $request->setSession($session);
        $request->cookies->set($session->getName(), 'abc');

        $listener = new CacheHeaderListener(3600);
        $listener->onKernelController(new ControllerEvent($this->createStub(HttpKernelInterface::class), static fn () => null, $request, HttpKernelInterface::MAIN_REQUEST));
        $session->getFlashBag()->get('success');

        $this->assertNotPublic($this->handle($request, listener: $listener));
    }

    public function testPageUsingACsrfTokenOfTheSessionIsNotCached(): void
    {
        $request = $this->pageRequest(CachedPage::class);
        $stack = new RequestStack();
        $stack->push($request);
        $inner = $this->createStub(CsrfStorage::class);
        $inner->method('getToken')->willReturn('secret');

        new TrackingTokenStorage($inner, $stack)->getToken('contact');

        $this->assertNotPublic($this->handle($request));
    }

    public function testTokenOfAnotherPageInTheSessionDoesNotMatter(): void
    {
        $request = $this->pageRequest(CachedPage::class);
        $session = new Session(new MockArraySessionStorage());
        $session->set('_csrf/some_admin_form', 'secret');
        $request->setSession($session);

        $this->assertTrue($this->handle($request)->headers->hasCacheControlDirective('public'));
    }

    private function assertNotPublic(Response $response): void
    {
        $this->assertFalse($response->headers->hasCacheControlDirective('public'));
    }

    private function pageRequest(string $class): Request
    {
        $translation = new class($class) {
            public function __construct(private readonly string $class)
            {
            }

            public function getNode(): object
            {
                return new class($this->class) {
                    public function __construct(private readonly string $class)
                    {
                    }

                    public function getRefEntityName(): string
                    {
                        return $this->class;
                    }
                };
            }
        };

        return new Request(attributes: ['_nodeTranslation' => $translation, 'preview' => false]);
    }

    private function handle(Request $request, ?TokenStorage $storage = null, ?Response $response = null, ?CacheHeaderListener $listener = null): Response
    {
        $response ??= new Response('page');
        $listener ??= new CacheHeaderListener(3600, $storage ?? new TokenStorage());
        $listener->onKernelResponse(new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response));

        return $response;
    }
}

#[HttpCache(sharedMaxAge: 120)]
class CachedPage
{
}

#[HttpCache]
class ParentPage
{
}

class InheritingPage extends ParentPage
{
}

class PlainPage
{
}
