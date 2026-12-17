<?php

use Doctrine\ORM\Events;
use Hgabka\HttpCacheBundle\Csrf\TrackingTokenStorage;
use Hgabka\HttpCacheBundle\EventListener\CacheHeaderListener;
use Hgabka\HttpCacheBundle\EventListener\ContentChangeListener;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

// imported only when the cache is enabled: the Doctrine tags cannot be taken back later
return static function (ContainerConfigurator $container): void {
    $services = $container->services()->defaults()->autowire()->autoconfigure();

    $services->set(CacheHeaderListener::class)
        ->arg('$defaultSharedMaxAge', param('hgabka_http_cache.default_shared_max_age'));

    $services->set(ContentChangeListener::class)
        ->arg('$watched', param('hgabka_http_cache.purge_on_change'))
        ->tag('doctrine.event_listener', ['event' => Events::onFlush])
        ->tag('doctrine.event_listener', ['event' => Events::postFlush]);

    $services->set(TrackingTokenStorage::class)
        ->decorate('security.csrf.token_storage', null, 0, ContainerInterface::IGNORE_ON_INVALID_REFERENCE)
        ->args([service('.inner'), service('request_stack')]);
};
