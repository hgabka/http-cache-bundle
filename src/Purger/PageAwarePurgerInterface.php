<?php

namespace Hgabka\HttpCacheBundle\Purger;

/**
 * A purger that wants to know when only the content of some pages changed.
 */
interface PageAwarePurgerInterface extends CachePurgerInterface
{
    /**
     * Empties everything, like purgeAll(), because of a change of the content of these pages only.
     *
     * @param list<array{id: int, locale: string, url: string, parentUrl: null|string}> $pages may be empty: the flush did not tell the page
     */
    public function purgeAllFor(array $pages): void;
}
