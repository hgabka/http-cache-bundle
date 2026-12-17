<?php

namespace Hgabka\HttpCacheBundle\Csrf;

use SensitiveParameter;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Csrf\TokenStorage\ClearableTokenStorageInterface;
use Symfony\Component\Security\Csrf\TokenStorage\TokenStorageInterface;

/**
 * Notes that the page being built uses a CSRF token of the session: such a page belongs to one visitor.
 * Stateless tokens do not reach the storage.
 */
final readonly class TrackingTokenStorage implements ClearableTokenStorageInterface
{
    public const string USED = '_http_cache_csrf_token';

    public function __construct(
        private TokenStorageInterface $inner,
        private RequestStack $requestStack,
    ) {
    }

    public function getToken(string $tokenId): string
    {
        $this->markUsed();

        return $this->inner->getToken($tokenId);
    }

    public function setToken(string $tokenId, #[SensitiveParameter] string $token): void
    {
        $this->markUsed();
        $this->inner->setToken($tokenId, $token);
    }

    public function removeToken(string $tokenId): ?string
    {
        return $this->inner->removeToken($tokenId);
    }

    public function hasToken(string $tokenId): bool
    {
        $this->markUsed();

        return $this->inner->hasToken($tokenId);
    }

    public function clear(): void
    {
        if ($this->inner instanceof ClearableTokenStorageInterface) {
            $this->inner->clear();
        }
    }

    private function markUsed(): void
    {
        $this->requestStack->getMainRequest()?->attributes->set(self::USED, true);
    }
}
