<?php

namespace Hgabka\HttpCacheBundle\Tests;

use Hgabka\HttpCacheBundle\DependencyInjection\HttpCachePass;
use Hgabka\HttpCacheBundle\EventListener\AdminMenuListener;
use Hgabka\HttpCacheBundle\HgabkaHttpCacheBundle;
use Hgabka\HttpCacheBundle\Purger\CachePurgerInterface;
use Hgabka\HttpCacheBundle\Purger\NotifyingPurger;
use Hgabka\HttpCacheBundle\Purger\StorePurger;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * The whole chain in a small application: headers, reverse proxy, store and purging.
 */
#[CoversNothing]
class KernelTest extends TestCase
{
    private static string $directory;

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir() . '/hg_http_cache_' . bin2hex(random_bytes(4));
    }

    public static function tearDownAfterClass(): void
    {
        (new Filesystem())->remove(self::$directory);
    }

    public function testCachedPageIsServedWithoutTheApplicationUntilPurged(): void
    {
        $kernel = $this->kernel();

        $first = $this->get($kernel, '/cached');
        $this->assertStringContainsString('s-maxage=600', (string) $first->headers->get('Cache-Control'));
        $this->assertStringContainsString('public', (string) $first->headers->get('Cache-Control'));

        $this->assertSame($first->getContent(), $this->get($kernel, '/cached')->getContent());
        // a visitor with cookies and a campaign link get the same entry
        $this->assertSame($first->getContent(), $this->get($kernel, '/cached?utm_source=x&gclid=1', ['PHPSESSID' => 'abc'])->getContent());
        // another query parameter is another page
        $this->assertNotSame($first->getContent(), $this->get($kernel, '/cached?page=2')->getContent());

        $kernel->boot();
        $purger = $kernel->getContainer()->get('test_purger');
        $this->assertInstanceOf(StorePurger::class, $purger);
        $purger->purgeAll();

        $this->assertNotSame($first->getContent(), $this->get($kernel, '/cached')->getContent());
    }

    public function testCacheClearEmptiesTheHttpCacheToo(): void
    {
        $kernel = $this->kernel();
        $first = $this->get($kernel, '/cached')->getContent();
        $this->assertSame($first, $this->get($kernel, '/cached')->getContent());

        // what "cache:clear" calls
        $kernel->boot();
        $kernel->getContainer()->get('test_clearer')->clear($kernel->getCacheDir());

        $this->assertNotSame($first, $this->get($kernel, '/cached')->getContent());
    }

    public function testRouteWithoutTheSettingIsNotStored(): void
    {
        $kernel = $this->kernel();

        $this->assertNotSame($this->get($kernel, '/live')->getContent(), $this->get($kernel, '/live')->getContent());
    }

    public function testVisitorsWithoutTheRequiredCookieReachTheApplication(): void
    {
        $kernel = $this->kernel(['bypass_without_cookie' => 'locale']);
        $cookie = ['locale' => 'hu'];

        $stored = $this->get($kernel, '/cached?c=1', $cookie)->getContent();
        $this->assertSame($stored, $this->get($kernel, '/cached?c=1', $cookie)->getContent());
        $this->assertNotSame($stored, $this->get($kernel, '/cached?c=1')->getContent());
        $this->assertSame($stored, $this->get($kernel, '/cached?c=1', [], 'Googlebot')->getContent());
    }

    public function testConfiguredTargetsTurnThePurgerIntoTheNotifyingOne(): void
    {
        $kernel = $this->kernel(['notify' => ['frontend' => ['url' => 'https://front.example/hook', 'secret' => 'x']]]);
        $kernel->boot();

        $this->assertInstanceOf(NotifyingPurger::class, $kernel->getContainer()->get('test_purger'));
    }

    public function testTheNotificationGoesOutWhenTheRequestIsTerminated(): void
    {
        $kernel = $this->kernel(['notify' => ['frontend' => ['url' => 'https://front.example/hook', 'secret' => 'x']]]);
        $kernel->boot();

        $listeners = array_map(static fn (array $listener): string => $listener[0]::class, $kernel->getContainer()->get('event_dispatcher')->getListeners('kernel.terminate'));
        $this->assertContains(NotifyingPurger::class, $listeners);
        $listeners = array_map(static fn (array $listener): string => $listener[0]::class, $kernel->getContainer()->get('event_dispatcher')->getListeners('console.terminate'));
        $this->assertContains(NotifyingPurger::class, $listeners);
    }

    public function testNoTargetsKeepTheStorePurger(): void
    {
        $kernel = $this->kernel();
        $kernel->boot();

        $this->assertInstanceOf(StorePurger::class, $kernel->getContainer()->get('test_purger'));
    }

    public function testDisabledBundleChangesNothing(): void
    {
        $kernel = $this->kernel(['enabled' => false]);

        $first = $this->get($kernel, '/cached');
        $this->assertStringContainsString('private', (string) $first->headers->get('Cache-Control'));
        $this->assertNotSame($first->getContent(), $this->get($kernel, '/cached')->getContent());
    }

    public function testDisabledBundleRegistersNoDoctrineListener(): void
    {
        $container = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => self::$directory]));
        $extension = (new HgabkaHttpCacheBundle())->getContainerExtension();
        $extension->load([['enabled' => false]], $container);

        $this->assertSame([], $container->findTaggedServiceIds('doctrine.event_listener'));
    }

    public function testDisabledBundleHasNoMenuLink(): void
    {
        $container = new ContainerBuilder(new ParameterBag(['hgabka_http_cache.enabled' => false]));
        foreach (['security.authorization_checker', 'security.csrf.token_manager', 'translator'] as $id) {
            $container->register($id, stdClass::class);
        }
        $container->register(AdminMenuListener::class);

        (new HttpCachePass())->process($container);

        $this->assertFalse($container->hasDefinition(AdminMenuListener::class));
    }

    /**
     * @param array<string, string> $cookies
     */
    private function get(Kernel $kernel, string $uri, array $cookies = [], string $userAgent = 'Browser'): Response
    {
        $request = Request::create($uri, cookies: $cookies, server: ['HTTP_USER_AGENT' => $userAgent]);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return $response;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function kernel(array $config = []): Kernel
    {
        $config += ['enabled' => true];
        $directory = self::$directory . '/' . md5(serialize($config) . $this->name());

        return new class($config, $directory) extends Kernel {
            use MicroKernelTrait;

            /**
             * @param array<string, mixed> $config
             */
            public function __construct(private readonly array $config, private readonly string $directory)
            {
                parent::__construct('test_' . substr(md5($directory), 0, 8), false);
            }

            public function registerBundles(): iterable
            {
                return [new FrameworkBundle(), new HgabkaHttpCacheBundle()];
            }

            public function getCacheDir(): string
            {
                return $this->directory . '/cache';
            }

            public function getShareDir(): ?string
            {
                return $this->getCacheDir();
            }

            public function getLogDir(): string
            {
                return $this->directory . '/log';
            }

            public function getProjectDir(): string
            {
                return $this->directory;
            }

            public function page(Request $request): Response
            {
                return new Response(bin2hex(random_bytes(8)));
            }

            protected function configureContainer(ContainerConfigurator $container): void
            {
                $container->extension('framework', ['secret' => 's', 'test' => false]);
                $container->extension('hgabka_http_cache', $this->config);
                $container->services()->alias('test_purger', CachePurgerInterface::class)->public();
                $container->services()->alias('test_clearer', 'cache_clearer')->public();
                $container->services()->set('logger', \Psr\Log\NullLogger::class);
            }

            protected function configureRoutes(RoutingConfigurator $routes): void
            {
                $routes->add('cached', '/cached')->controller('kernel::page')->defaults(['_http_cache' => 600]);
                $routes->add('live', '/live')->controller('kernel::page');
            }
        };
    }
}
