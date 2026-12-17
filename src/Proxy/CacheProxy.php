<?php

namespace Hgabka\HttpCacheBundle\Proxy;

use Symfony\Bundle\FrameworkBundle\HttpCache\HttpCache;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class CacheProxy extends HttpCache
{
    private ?string $requiredCookie = null;

    private string $crawlerPattern = '';

    public function setBypass(?string $requiredCookie, string $crawlerPattern): void
    {
        $this->requiredCookie = $requiredCookie;
        $this->crawlerPattern = $crawlerPattern;
    }

    protected function lookup(Request $request, bool $catch = false): Response
    {
        if ($this->isBypassed($request)) {
            return $this->pass($request, $catch);
        }

        return parent::lookup($request, $catch);
    }

    private function isBypassed(Request $request): bool
    {
        if (null === $this->requiredCookie || $request->cookies->has($this->requiredCookie)) {
            return false;
        }

        return '' === $this->crawlerPattern || 1 !== preg_match($this->crawlerPattern, (string) $request->headers->get('User-Agent'));
    }
}
