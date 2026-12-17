<?php

namespace Hgabka\HttpCacheBundle\Tests;

use Hgabka\HttpCacheBundle\Controller\ClearController;
use Hgabka\HttpCacheBundle\EventListener\AdminMenuListener;
use Hgabka\HttpCacheBundle\Purger\CachePurgerInterface;
use Knp\Menu\MenuFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sonata\AdminBundle\Event\ConfigureMenuEvent;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[CoversClass(AdminMenuListener::class)]
#[CoversClass(ClearController::class)]
class AdminTest extends TestCase
{
    public function testMenuGroupWithTheLink(): void
    {
        $menu = $this->menu(granted: true);

        $item = $menu->getChild('hg_http_cache.group')?->getChild('hg_http_cache.clear');
        $this->assertSame('/admin/http-cache/clear?_token=t', $item?->getUri());
    }

    public function testNoMenuWithoutTheRole(): void
    {
        $this->assertNull($this->menu(granted: false)->getChild('hg_http_cache.group'));
    }

    public function testClearingPurgesAndGoesBack(): void
    {
        $purger = $this->createMock(CachePurgerInterface::class);
        $purger->expects($this->once())->method('purgeAll');

        $response = $this->controller($purger)($this->request('t', 'http://site.test/admin/cms/list'));

        $this->assertSame('http://site.test/admin/cms/list', $response->getTargetUrl());
    }

    public function testWrongTokenPurgesNothing(): void
    {
        $purger = $this->createMock(CachePurgerInterface::class);
        $purger->expects($this->never())->method('purgeAll');

        $this->expectException(AccessDeniedException::class);
        $this->controller($purger)($this->request('bad', ''));
    }

    private function request(string $token, string $referer): Request
    {
        $request = Request::create('http://site.test/admin/http-cache/clear', 'GET', ['_token' => $token], server: ['HTTP_REFERER' => $referer]);
        $request->setSession(new Session(new MockArraySessionStorage()));

        return $request;
    }

    private function controller(CachePurgerInterface $purger): ClearController
    {
        return new ClearController($purger, $this->checker(true), $this->tokens(), $this->createStub(TranslatorInterface::class));
    }

    private function checker(bool $granted): AuthorizationCheckerInterface
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn($granted);

        return $checker;
    }

    private function tokens(): CsrfTokenManagerInterface
    {
        $tokens = $this->createStub(CsrfTokenManagerInterface::class);
        $tokens->method('getToken')->willReturn(new CsrfToken(ClearController::TOKEN_ID, 't'));
        $tokens->method('isTokenValid')->willReturnCallback(static fn (CsrfToken $token): bool => 't' === $token->getValue());

        return $tokens;
    }

    private function menu(bool $granted): \Knp\Menu\ItemInterface
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $name, array $params): string => '/admin/http-cache/clear?' . http_build_query($params));

        $factory = new MenuFactory();
        $event = new ConfigureMenuEvent($factory, $factory->createItem('root'));
        (new AdminMenuListener($urls, $this->checker($granted), $this->tokens()))($event);

        return $event->getMenu();
    }
}
