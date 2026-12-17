<?php

namespace Hgabka\HttpCacheBundle\Purger;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\CacheClearer\CacheClearerInterface;
use Throwable;

/**
 * "cache:clear" keeps the directory of the HTTP cache: without this the pages of the previous version
 * would be served after a deployment that updates the files in place.
 */
final readonly class CacheClearer implements CacheClearerInterface
{
    public function __construct(
        private CachePurgerInterface $purger,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function clear(string $cacheDir): void
    {
        try {
            $this->purger->purgeAll();
        } catch (Throwable $e) {
            // e.g. files of another user: the deployment goes on
            $this->logger?->error('The HTTP cache could not be purged.', ['exception' => $e]);
        }
    }
}
