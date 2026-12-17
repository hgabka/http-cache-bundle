<?php

namespace Hgabka\HttpCacheBundle\Purger;

interface CachePurgerInterface
{
    public function purgeAll(): void;

    /**
     * @param list<string> $tags
     */
    public function purgeTags(array $tags): void;
}
