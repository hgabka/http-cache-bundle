<?php

namespace Hgabka\HttpCacheBundle\Block;

use Sonata\BlockBundle\Block\BlockContextInterface;
use Sonata\BlockBundle\Block\Service\AbstractBlockService;
use Symfony\Component\HttpFoundation\Response;

/**
 * The "empty the page cache" button of the admin dashboard.
 */
final class PurgeBlockService extends AbstractBlockService
{
    public function execute(BlockContextInterface $blockContext, ?Response $response = null): Response
    {
        return $this->renderResponse('@HgabkaHttpCache/Block/purge.html.twig', [
            'block' => $blockContext->getBlock(),
            'settings' => $blockContext->getSettings(),
        ], $response);
    }
}
