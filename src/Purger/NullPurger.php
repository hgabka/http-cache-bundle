<?php

namespace Hgabka\HttpCacheBundle\Purger;

/**
 * Used while the cache is disabled.
 */
final readonly class NullPurger implements CachePurgerInterface
{
    public function purgeAll(): void
    {
    }

    public function purgeTags(array $tags): void
    {
    }
}
