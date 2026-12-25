<?php

namespace Hgabka\HttpCacheBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\UnitOfWork;
use Hgabka\HttpCacheBundle\EventListener\ContentChangeListener;
use Hgabka\HttpCacheBundle\Purger\CachePurgerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

#[CoversClass(ContentChangeListener::class)]
class ContentChangeListenerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<string>, int}>
     */
    public static function classes(): iterable
    {
        yield 'bundle entity' => ['Hgabka\MenuBundle\Entity\MenuItem', [], 1];
        yield 'edit lock' => ['Hgabka\NodeBundle\Entity\NodeVersionLock', [], 0];
        yield 'other entity' => ['App\Entity\ContactMessage', [], 0];
        yield 'configured class' => [stdClass::class, [stdClass::class], 1];
        yield 'configured namespace' => ['App\Entity\Technology', ['App\Entity\\'], 1];
    }

    /**
     * @param list<string> $watched
     */
    #[DataProvider('classes')]
    public function testOnlyContentChangesPurge(string $class, array $watched, int $purges): void
    {
        $purger = $this->createMock(CachePurgerInterface::class);
        $purger->expects($this->exactly($purges))->method('purgeAll');

        $this->flush(new ContentChangeListener($purger, $watched), $class);
    }

    public function testPurgesAgainAtTheEndOfTheRequest(): void
    {
        $purger = $this->createMock(CachePurgerInterface::class);
        $purger->expects($this->exactly(2))->method('purgeAll');
        $listener = new ContentChangeListener($purger, [stdClass::class]);

        $this->flush($listener, stdClass::class);
        $listener->onTerminate();
        $listener->onTerminate();
    }

    public function testFailingPurgeDoesNotFailTheSaving(): void
    {
        $purger = $this->createMock(CachePurgerInterface::class);
        $purger->expects($this->once())->method('purgeAll')->willThrowException(new RuntimeException('read only'));

        $this->flush(new ContentChangeListener($purger, [stdClass::class]), stdClass::class);
    }

    private function flush(ContentChangeListener $listener, string $class): void
    {
        $uow = $this->createStub(UnitOfWork::class);
        $uow->method('getScheduledEntityInsertions')->willReturn([]);
        $uow->method('getScheduledEntityUpdates')->willReturn([new stdClass()]);
        $uow->method('getScheduledEntityDeletions')->willReturn([]);
        $uow->method('getEntityChangeSet')->willReturn([]);
        $uow->method('getScheduledCollectionUpdates')->willReturn([]);
        $uow->method('getScheduledCollectionDeletions')->willReturn([]);

        $metadata = $this->createStub(ClassMetadata::class);
        $metadata->method('getName')->willReturn($class);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getUnitOfWork')->willReturn($uow);
        $em->method('getClassMetadata')->willReturn($metadata);

        $listener->onFlush(new OnFlushEventArgs($em));
        $listener->postFlush(new PostFlushEventArgs($em));
    }
}
