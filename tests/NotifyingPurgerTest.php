<?php

namespace Hgabka\HttpCacheBundle\Tests;

use Hgabka\HttpCacheBundle\Event\NotificationPayloadEvent;
use Hgabka\HttpCacheBundle\Purger\CachePurgerInterface;
use Hgabka\HttpCacheBundle\Purger\NotifyingPurger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(NotifyingPurger::class)]
class NotifyingPurgerTest extends TestCase
{
    private const array TARGETS = ['frontend' => ['url' => 'https://front.example/hook', 'secret' => 's3cret', 'timeout' => 2]];

    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $requests = [];

    public function testPurgesTheInnerPurgerRightAway(): void
    {
        $inner = $this->createMock(CachePurgerInterface::class);
        $inner->expects($this->once())->method('purgeAll');
        $inner->expects($this->once())->method('purgeTags')->with(['a']);

        $purger = $this->purger(inner: $inner);
        $purger->purgeAll();
        $purger->purgeTags(['a']);

        $this->assertSame([], $this->requests, 'nothing goes out before the end of the request');
    }

    public function testSendsOneSignedNotificationForSeveralPurges(): void
    {
        $purger = $this->purger();
        $purger->purgeAll();
        $purger->purgeAll();
        $purger->purgeTags(['node-1', 'node-1', 'node-2']);
        $purger->notify();
        $purger->notify();

        $this->assertCount(1, $this->requests);
        $request = $this->requests[0];
        $this->assertSame('POST', $request['method']);
        $this->assertSame('https://front.example/hook', $request['url']);

        $body = json_decode($request['options']['body'], true);
        $this->assertSame('content.changed', $body['event']);
        $this->assertTrue($body['all']);
        $this->assertSame(['node-1', 'node-2'], $body['tags']);

        $headers = $this->headers($request['options']);
        $this->assertSame(
            'sha256=' . hash_hmac('sha256', $headers['x-hgabka-timestamp'] . '.' . $request['options']['body'], 's3cret'),
            $headers['x-hgabka-signature'],
        );
    }

    public function testTellsThePagesWhenOnlyTheyChanged(): void
    {
        $page = ['id' => 7, 'locale' => 'hu', 'url' => 'rolunk', 'parentUrl' => ''];
        $purger = $this->purger();
        $purger->purgeAllFor([]);
        $purger->purgeAllFor([$page]);
        $purger->purgeAllFor([$page]);
        $purger->notify();

        $body = json_decode($this->requests[0]['options']['body'], true);
        $this->assertTrue($body['all']);
        $this->assertSame('pages', $body['scope']);
        $this->assertSame([$page], $body['pages']);
    }

    public function testAnyOtherChangeMakesTheScopeAll(): void
    {
        $purger = $this->purger();
        $purger->purgeAllFor([['id' => 7, 'locale' => 'hu', 'url' => 'rolunk', 'parentUrl' => null]]);
        $purger->purgeAll();
        $purger->notify();
        // a content change without a known page
        $purger->purgeAllFor([]);
        $purger->notify();

        foreach ($this->requests as $request) {
            $body = json_decode($request['options']['body'], true);
            $this->assertSame('all', $body['scope']);
            $this->assertSame([], $body['pages']);
        }
    }

    public function testNothingIsSentWithoutAPurge(): void
    {
        $this->purger()->notify();

        $this->assertSame([], $this->requests);
    }

    public function testTheNextRequestStartsFromScratch(): void
    {
        $purger = $this->purger();
        $purger->purgeTags(['a']);
        $purger->notify();
        $purger->purgeAll();
        $purger->notify();

        $this->assertCount(2, $this->requests);
        $this->assertSame(['all' => false, 'tags' => ['a']], $this->subset($this->requests[0]));
        $this->assertSame(['all' => true, 'tags' => []], $this->subset($this->requests[1]));
    }

    public function testResetSendsWhatIsPendingForWorkers(): void
    {
        $purger = $this->purger();
        $purger->purgeAll();
        $purger->reset();

        $this->assertCount(1, $this->requests);
    }

    public function testListenerCanReshapeThePayloadPerTarget(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(NotificationPayloadEvent::class, static function (NotificationPayloadEvent $event): void {
            $event->setPayload(['target' => $event->getTarget(), 'paths' => ['/']]);
        });

        $purger = $this->purger(dispatcher: $dispatcher);
        $purger->purgeAll();
        $purger->notify();

        $this->assertSame(['target' => 'frontend', 'paths' => ['/']], json_decode($this->requests[0]['options']['body'], true));
    }

    public function testEveryTargetGetsItsOwnSignature(): void
    {
        $purger = $this->purger(targets: [
            'a' => ['url' => 'https://a.example', 'secret' => 'one', 'timeout' => 1],
            'b' => ['url' => 'https://b.example', 'secret' => 'two', 'timeout' => 1],
        ]);
        $purger->purgeAll();
        $purger->notify();

        $this->assertCount(2, $this->requests);
        $this->assertNotSame(
            $this->headers($this->requests[0]['options'])['x-hgabka-signature'],
            $this->headers($this->requests[1]['options'])['x-hgabka-signature'],
        );
    }

    public function testUnreachableAndFailingTargetsAreLoggedNotThrown(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(2))->method('error');

        $client = new MockHttpClient([
            new MockResponse('', ['error' => 'connection refused']),
            new MockResponse('nope', ['http_code' => 500]),
        ]);

        $purger = new NotifyingPurger($this->createStub(CachePurgerInterface::class), $client, new EventDispatcher(), [
            'a' => ['url' => 'https://a.example', 'secret' => 'x', 'timeout' => 1],
            'b' => ['url' => 'https://b.example', 'secret' => 'x', 'timeout' => 1],
        ], $logger);
        $purger->purgeAll();
        $purger->notify();
    }

    /**
     * @param null|array<string, array{url: string, secret: string, timeout: float|int}> $targets
     */
    private function purger(?CachePurgerInterface $inner = null, ?EventDispatcher $dispatcher = null, ?array $targets = null): NotifyingPurger
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return new MockResponse('ok');
        });

        return new NotifyingPurger($inner ?? $this->createStub(CachePurgerInterface::class), $client, $dispatcher ?? new EventDispatcher(), $targets ?? self::TARGETS);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, string>
     */
    private function headers(array $options): array
    {
        $headers = [];
        foreach ($options['headers'] as $line) {
            [$name, $value] = explode(': ', $line, 2);
            $headers[strtolower($name)] = $value;
        }

        return $headers;
    }

    /**
     * @param array{options: array<string, mixed>} $request
     *
     * @return array{all: bool, tags: list<string>}
     */
    private function subset(array $request): array
    {
        $body = json_decode($request['options']['body'], true);

        return ['all' => $body['all'], 'tags' => $body['tags']];
    }
}
