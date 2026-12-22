<?php

namespace Hgabka\HttpCacheBundle\Controller;

use Hgabka\HttpCacheBundle\Purger\CachePurgerInterface;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ClearController
{
    public const string ROLE = 'ROLE_HTTP_CACHE_PURGE';
    public const string TOKEN_ID = 'hgabka_http_cache_clear';

    public function __construct(
        private CachePurgerInterface $purger,
        private AuthorizationCheckerInterface $authorizationChecker,
        private CsrfTokenManagerInterface $csrfTokenManager,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws InvalidArgumentException
     * @throws SessionNotFoundException
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $token = new CsrfToken(self::TOKEN_ID, (string) $request->query->get('_token'));
        if (!$this->authorizationChecker->isGranted(self::ROLE) || !$this->csrfTokenManager->isTokenValid($token)) {
            throw new AccessDeniedException();
        }

        $this->purger->purgeAll();

        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('sonata_flash_success', $this->translator->trans('hg_http_cache.cleared'));
        }

        // back to where the link was, but never to another site
        $referer = (string) $request->headers->get('referer');
        $target = str_starts_with($referer, $request->getSchemeAndHttpHost() . '/') ? $referer : $request->getBaseUrl() . '/';

        return new RedirectResponse($target);
    }
}
