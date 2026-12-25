<?php

namespace Hgabka\HttpCacheBundle\EventListener;

use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Hgabka\HttpCacheBundle\Purger\CachePurgerInterface;
use Hgabka\HttpCacheBundle\Purger\PageAwarePurgerInterface;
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

    private bool $global = false;

    /** @var array<string, array{id: int, locale: string, url: string, parentUrl: null|string}> the pages of this flush */
    private array $pages = [];

    private bool $purged = false;

    private bool $purgedGlobal = false;

    /** @var array<string, array{id: int, locale: string, url: string, parentUrl: null|string}> */
    private array $purgedPages = [];

    /**
     * @param list<string> $watched classes, interfaces or namespaces (ending with a backslash)
     */
    public function __construct(
        private readonly CachePurgerInterface $purger,
        private readonly array $watched = [],
        private readonly ?LoggerInterface $logger = null,
        private readonly ChangeClassifier $classifier = new ChangeClassifier(),
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();

        // [entity, is it an update]
        $changes = [];
        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            $changes[] = [$entity, false];
        }
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            $changes[] = [$entity, true];
        }
        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            $changes[] = [$entity, false];
        }
        foreach ([...array_values($uow->getScheduledCollectionUpdates()), ...array_values($uow->getScheduledCollectionDeletions())] as $collection) {
            $changes[] = [$collection->getOwner(), true];
        }

        foreach ($changes as [$entity, $isUpdate]) {
            if (null === $entity) {
                continue;
            }
            $class = $em->getClassMetadata($entity::class)->getName();
            if (!$this->isWatched($class)) {
                continue;
            }

            $this->changed = true;
            $fields = $isUpdate ? array_map('strval', array_keys($uow->getEntityChangeSet($entity))) : [];
            $pages = $this->classifier->classify($entity, $class, $isUpdate, $fields);
            if (null === $pages) {
                $this->global = true;

                return;
            }
            foreach ($pages as $page) {
                $this->pages[$page['id'] . ':' . $page['locale']] = $page;
            }
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ($this->changed) {
            $this->changed = false;
            $this->purged = true;
            $this->purgedGlobal = $this->purgedGlobal || $this->global;
            $this->purgedPages = [...$this->purgedPages, ...$this->pages];
            $this->purge($this->global, $this->pages);
            $this->global = false;
            $this->pages = [];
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
            $this->purge($this->purgedGlobal, $this->purgedPages);
            $this->reset();
        }
    }

    public function reset(): void
    {
        $this->changed = false;
        $this->global = false;
        $this->pages = [];
        $this->purged = false;
        $this->purgedGlobal = false;
        $this->purgedPages = [];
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

    /**
     * @param array<string, array{id: int, locale: string, url: string, parentUrl: null|string}> $pages
     */
    private function purge(bool $global, array $pages): void
    {
        try {
            if (!$global && $this->purger instanceof PageAwarePurgerInterface) {
                $this->purger->purgeAllFor(array_values($pages));
            } else {
                $this->purger->purgeAll();
            }
        } catch (Throwable $e) {
            // saving the content must not fail because of the cache
            $this->logger?->error('The HTTP cache could not be purged.', ['exception' => $e]);
        }
    }
}
