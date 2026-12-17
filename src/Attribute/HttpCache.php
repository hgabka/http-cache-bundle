<?php

namespace Hgabka\HttpCacheBundle\Attribute;

use Attribute;

/**
 * Put on a page entity: its public pages may be stored by the reverse proxy.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class HttpCache
{
    /**
     * @param null|int $sharedMaxAge seconds; null: the configured default
     */
    public function __construct(public ?int $sharedMaxAge = null)
    {
    }
}
