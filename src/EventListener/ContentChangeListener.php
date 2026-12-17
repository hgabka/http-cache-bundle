<?php

namespace Hgabka\HttpCacheBundle\EventListener;

use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Hgabka\HttpCacheBundle\Purger\CachePurgerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

/**
 * Empties the cache when content changes. It listens to Doctrine, so publishing from the console is covered too.
 */
final class ContentChangeListener implements ResetInterface
{
    private const array NAMESPACES = [
        'Hgabka\NodeBundle\Entity\\',
        'Hgabka\PagePartBundle\Entity\\',
        'Hgabka\MenuBundle\Entity\\',
        'Hgabka\SettingsBundle\Entity\\',
        'Hgabka\MediaBundle\Entity\\',
        'Hgabka\SeoBundle\Entity\\',
        'Hgabka\TranslatorBundle\Entity\\',
        'Hgabka\SimpleContentBundle\Entity\\',
    ];

    // pages and page parts of the project
    private const array INTERFACES = [
        'Hgabka\NodeBundle\Entity\HasNodeInterface',
        'Hgabka\PagePartBundle\Helper\PagePartInterface',
    ];

    // they change without any visible effect
    private const array IGNORED = [
        'Hgabka\NodeBundle\Entity\NodeVersionLock',
        'Hgabka\NodeBundle\Entity\QueuedNodeTranslationAction',
    ];

    private bool $changed = false;

    private bool $purged = false;

    /**
     * @param list<string> $watched classes, interfaces or namespaces (ending with a backslash)
     */
    public function __construct(
        private readonly CachePurgerInterface $purger,
        private readonly array $watched = [],
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();

        $entities = [
            ...array_values($uow->getScheduledEntityInsertions()),
            ...array_values($uow->getScheduledEntityUpdates()),
            ...array_values($uow->getScheduledEntityDeletions()),
        ];
        foreach ([...array_values($uow->getScheduledCollectionUpdates()), ...array_values($uow->getScheduledCollectionDeletions())] as $collection) {
            $entities[] = $collection->getOwner();
        }

        foreach ($entities as $entity) {
            if (null !== $entity && $this->isWatched($em->getClassMetadata($entity::class)->getName())) {
                $this->changed = true;

                return;
            }
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ($this->changed) {
            $this->changed = false;
            $this->purged = true;
            $this->purge();
        }
    }

    /**
     * Once more at the end: inside a transaction the flush precedes the commit, so a page rendered in between
     * could have been stored with the old content.
     */
    #[AsEventListener(event: KernelEvents::TERMINATE)]
    #[AsEventListener(event: ConsoleEvents::TERMINATE)]
    public function onTerminate(): void
    {
        if ($this->purged) {
            $this->purged = false;
            $this->purge();
        }
    }

    public function reset(): void
    {
        $this->changed = false;
        $this->purged = false;
    }

    private function isWatched(string $class): bool
    {
        foreach (self::IGNORED as $ignored) {
            if ($class === $ignored || is_a($class, $ignored, true)) {
                return false;
            }
        }

        foreach ([...self::NAMESPACES, ...self::INTERFACES, ...$this->watched] as $watched) {
            if (str_ends_with($watched, '\\') ? str_starts_with($class, $watched) : is_a($class, $watched, true)) {
                return true;
            }
        }

        return false;
    }

    private function purge(): void
    {
        try {
            $this->purger->purgeAll();
        } catch (Throwable $e) {
            // saving the content must not fail because of the cache
            $this->logger?->error('The HTTP cache could not be purged.', ['exception' => $e]);
        }
    }
}
