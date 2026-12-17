<?php

use Hgabka\HttpCacheBundle\Controller\ClearController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

// import it under the admin prefix
return static function (RoutingConfigurator $routes): void {
    $routes->add('hgabka_http_cache_clear', '/http-cache/clear')
        ->controller(ClearController::class)
        ->methods(['POST']);
};
