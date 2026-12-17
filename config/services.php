<?php

use Hgabka\HttpCacheBundle\Command\ClearCommand;
use Hgabka\HttpCacheBundle\Controller\ClearController;
use Hgabka\HttpCacheBundle\EventListener\AdminMenuListener;
use Hgabka\HttpCacheBundle\Purger\CacheClearer;
use Hgabka\HttpCacheBundle\Purger\CachePurgerInterface;
use Hgabka\HttpCacheBundle\Purger\NullPurger;
use Hgabka\HttpCacheBundle\Purger\StorePurger;
use Sonata\AdminBundle\Event\ConfigureMenuEvent;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()->defaults()->autowire()->autoconfigure();

    $services->set(StorePurger::class)->args([service('http_cache.store')]);
    $services->set(NullPurger::class);
    $services->alias(CachePurgerInterface::class, StorePurger::class);

    $services->set(CacheClearer::class)->tag('kernel.cache_clearer');
    $services->set(ClearCommand::class);
    $services->set(ClearController::class)->public()->tag('controller.service_arguments');

    if (class_exists(ConfigureMenuEvent::class)) {
        $services->set(AdminMenuListener::class);
    }
};
