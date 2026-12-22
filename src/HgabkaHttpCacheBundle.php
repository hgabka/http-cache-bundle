<?php

namespace Hgabka\HttpCacheBundle;

use Hgabka\HttpCacheBundle\DependencyInjection\HttpCachePass;
use Hgabka\HttpCacheBundle\Purger\CachePurgerInterface;
use Hgabka\HttpCacheBundle\Purger\NotifyingPurger;
use Hgabka\HttpCacheBundle\Purger\StorePurger;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

class HgabkaHttpCacheBundle extends AbstractBundle
{
    protected string $extensionAlias = 'hgabka_http_cache';

    /**
     * @throws InvalidArgumentException
     */
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info('Turns the reverse proxy, the cache headers and the purging on (it cannot be an env variable)')
                    ->defaultFalse()
                ->end()
                ->integerNode('default_shared_max_age')->min(1)->defaultValue(3600)->end()
                ->scalarNode('bypass_without_cookie')
                    ->info('Visitors without this cookie are passed to the application (e.g. for a language detection on the first visit)')
                    ->defaultNull()
                ->end()
                ->scalarNode('crawler_pattern')
                    ->info('User agents that are served from the cache even without the cookie above')
                    ->defaultValue('/bot|crawl|spider|slurp|google|mediapartners|bingpreview|facebookexternalhit|embedly|quora link preview|lighthouse|pagespeed/i')
                ->end()
                ->arrayNode('ignored_query_params')
                    ->info('Query parameters that do not change the page; a trailing * matches a prefix')
                    ->scalarPrototype()->end()
                    ->defaultValue(['utm_*', 'gclid', 'fbclid'])
                ->end()
                ->arrayNode('purge_on_change')
                    ->info('Further entity classes, interfaces or namespaces (ending with \) whose change empties the cache')
                    ->scalarPrototype()->end()
                    ->defaultValue([])
                ->end()
                ->arrayNode('notify')
                    ->info('URLs that get a signed POST after the cache was emptied (needs symfony/http-client)')
                    ->useAttributeAsKey('name')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('url')->isRequired()->cannotBeEmpty()->end()
                            ->scalarNode('secret')->isRequired()->cannotBeEmpty()->info('Signs the request (HMAC-SHA256)')->end()
                            ->floatNode('timeout')->min(0.1)->defaultValue(3.0)->end()
                        ->end()
                    ->end()
                    ->defaultValue([])
                ->end()
            ->end()
        ;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws LogicException
     * @throws \Symfony\Component\DependencyInjection\Exception\InvalidArgumentException
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        foreach ($config as $name => $value) {
            $container->parameters()->set('hgabka_http_cache.' . $name, $value);
        }

        $container->import('../config/services.php');

        if ($config['enabled']) {
            if ([] !== $config['notify'] && !interface_exists(HttpClientInterface::class)) {
                throw new LogicException('The hgabka_http_cache.notify option needs the symfony/http-client package.');
            }

            $container->import('../config/listeners.php');

            if ([] !== $config['notify']) {
                $services = $container->services()->defaults()->autowire()->autoconfigure();
                $services->set(NotifyingPurger::class)
                    ->arg('$inner', service(StorePurger::class))
                    ->arg('$targets', param('hgabka_http_cache.notify'));
                $services->alias(CachePurgerInterface::class, NotifyingPurger::class);
            }
        }
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new HttpCachePass());
    }
}
