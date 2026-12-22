<?php

namespace Hgabka\HttpCacheBundle\DependencyInjection;

use Hgabka\HttpCacheBundle\Controller\ClearController;
use Hgabka\HttpCacheBundle\EventListener\AdminMenuListener;
use Hgabka\HttpCacheBundle\Proxy\CacheProxy;
use Hgabka\HttpCacheBundle\Proxy\CacheStore;
use Hgabka\HttpCacheBundle\Purger\CachePurgerInterface;
use Hgabka\HttpCacheBundle\Purger\NullPurger;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;

/**
 * Turns the reverse proxy of the FrameworkBundle on with our proxy and tag aware store, or wires
 * an idle purger when the bundle is disabled.
 */
readonly class HttpCachePass implements CompilerPassInterface
{
    /**
     * @throws InvalidArgumentException
     * @throws ParameterNotFoundException
     * @throws ServiceNotFoundException
     */
    public function process(ContainerBuilder $container): void
    {
        // the purge link needs a secured admin
        foreach (['security.authorization_checker', 'security.csrf.token_manager', 'translator'] as $service) {
            if (!$container->has($service)) {
                $container->removeDefinition(ClearController::class);
                $container->removeDefinition(AdminMenuListener::class);

                break;
            }
        }

        if (!$container->getParameter('hgabka_http_cache.enabled')) {
            $container->setAlias(CachePurgerInterface::class, NullPurger::class);
            // nothing to empty: no link in the menu
            $container->removeDefinition(AdminMenuListener::class);

            return;
        }

        $directory = $container->hasParameter('kernel.share_dir') ? '%kernel.share_dir%' : '%kernel.cache_dir%';

        $container->getDefinition('http_cache.store')
            ->setClass(CacheStore::class)
            ->setArguments([
                $directory . '/http_cache',
                '%hgabka_http_cache.ignored_query_params%',
            ]);

        $container->getDefinition('http_cache')
            ->setClass(CacheProxy::class)
            ->setPublic(true)
            ->addMethodCall('setBypass', [
                '%hgabka_http_cache.bypass_without_cookie%',
                '%hgabka_http_cache.crawler_pattern%',
            ]);
    }
}
