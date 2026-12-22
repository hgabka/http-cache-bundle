<?php

namespace Hgabka\HttpCacheBundle\Purger;

use RuntimeException;
use Toflar\Psr6HttpCacheStore\Psr6Store;

/**
 * Empties the store directly, without an HTTP request: it works from the console (cron) too.
 */
final readonly class StorePurger implements CachePurgerInterface
{
    public function __construct(private Psr6Store $store)
    {
    }

    public function purgeAll(): void
    {
        $this->store->clear();
    }

    /**
     * @throws RuntimeException
     */
    public function purgeTags(array $tags): void
    {
        $this->store->invalidateTags($tags);
    }
}
