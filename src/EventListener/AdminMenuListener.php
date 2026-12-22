<?php

namespace Hgabka\HttpCacheBundle\EventListener;

use Hgabka\HttpCacheBundle\Controller\ClearController;
use InvalidArgumentException;
use Sonata\AdminBundle\Event\ConfigureMenuEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The "Cache" group of the admin sidebar with the link that empties the page cache.
 */
#[AsEventListener(event: 'sonata.admin.event.configure.menu.sidebar')]
final readonly class AdminMenuListener
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private AuthorizationCheckerInterface $authorizationChecker,
        private CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     */
    public function __invoke(ConfigureMenuEvent $event): void
    {
        if (!$this->authorizationChecker->isGranted(ClearController::ROLE)) {
            return;
        }

        try {
            $url = $this->urlGenerator->generate('hgabka_http_cache_clear', [
                '_token' => $this->csrfTokenManager->getToken(ClearController::TOKEN_ID)->getValue(),
            ]);
        } catch (RouteNotFoundException) {
            // the project has not imported the routes of the bundle
            return;
        }

        $group = $event->getMenu()->addChild('hg_http_cache.group', ['label' => 'hg_http_cache.group']);
        $group->setExtra('translation_domain', 'messages');
        $group->setExtra('icon', '<i class="fa fa-bolt"></i>');

        $item = $group->addChild('hg_http_cache.clear', ['label' => 'hg_http_cache.clear', 'uri' => $url]);
        $item->setExtra('translation_domain', 'messages');
        $item->setExtra('icon', '<i class="fa fa-sync"></i>');
    }
}
