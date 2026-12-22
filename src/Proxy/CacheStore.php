<?php

namespace Hgabka\HttpCacheBundle\Proxy;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Lock\Exception\LockStorageException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Toflar\Psr6HttpCacheStore\Psr6Store;

use function strlen;

class CacheStore extends Psr6Store
{
    /**
     * @param list<string> $ignoredQueryParams
     *
     * @throws LockStorageException
     */
    public function __construct(string $directory, private readonly array $ignoredQueryParams = [])
    {
        if (!is_dir($directory)) {
            @mkdir($directory, 0o775, true);
        }

        parent::__construct([
            'cache_directory' => $directory,
            'lock_factory' => new LockFactory(new FlockStore($directory)),
        ]);
    }

    /**
     * The same page for every campaign link: the ignored parameters are not part of the key.
     */
    public function getCacheKey(Request $request): string
    {
        $query = $request->server->get('QUERY_STRING');
        if (empty($query) || [] === $this->ignoredQueryParams) {
            return parent::getCacheKey($request);
        }

        $kept = array_filter(explode('&', $query), fn (string $pair): bool => !$this->isIgnored(urldecode(explode('=', $pair, 2)[0])));

        $normalized = $request->duplicate();
        $normalized->server->set('QUERY_STRING', implode('&', $kept));

        return parent::getCacheKey($normalized);
    }

    private function isIgnored(string $name): bool
    {
        foreach ($this->ignoredQueryParams as $pattern) {
            if (str_ends_with($pattern, '*') ? str_starts_with($name, substr($pattern, 0, strlen($pattern) - 1)) : $name === $pattern) {
                return true;
            }
        }

        return false;
    }
}
