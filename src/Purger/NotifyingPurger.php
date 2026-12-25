<?php

namespace Hgabka\HttpCacheBundle\Purger;

use Hgabka\HttpCacheBundle\Event\NotificationPayloadEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Empties the cache, then tells the configured URLs that the content has changed (CDN, search index, a separate
 * frontend, ...). The request is signed, so the receiver can trust it:
 *
 *   X-Hgabka-Timestamp: <unix time>
 *   X-Hgabka-Signature: sha256=<hex hmac-sha256 of "<timestamp>.<body>" with the secret of the target>
 *
 * The notification goes out once, after the response was sent (and in a worker after the message was handled), so
 * the saving of the content is neither slowed down nor failed by an unreachable target.
 */
final class NotifyingPurger implements PageAwarePurgerInterface, ResetInterface
{
    public const string EVENT = 'content.changed';

    private bool $all = false;

    // something changed that may be seen anywhere
    private bool $global = false;

    /** @var array<string, array{id: int, locale: string, url: string, parentUrl: null|string}> */
    private array $pages = [];

    /** @var array<string, true> */
    private array $tags = [];

    /**
     * @param array<string, array{url: string, secret: string, timeout: float|int}> $targets keyed by name
     */
    public function __construct(
        private readonly CachePurgerInterface $inner,
        private readonly HttpClientInterface $client,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly array $targets,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function purgeAll(): void
    {
        $this->inner->purgeAll();
        $this->all = true;
        $this->global = true;
    }

    public function purgeAllFor(array $pages): void
    {
        $this->inner->purgeAll();
        $this->all = true;
        foreach ($pages as $page) {
            $this->pages[$page['id'] . ':' . $page['locale']] = $page;
        }
    }

    public function purgeTags(array $tags): void
    {
        $this->inner->purgeTags($tags);
        foreach ($tags as $tag) {
            $this->tags[$tag] = true;
        }
    }

    #[AsEventListener(event: KernelEvents::TERMINATE)]
    #[AsEventListener(event: ConsoleEvents::TERMINATE)]
    public function notify(): void
    {
        if (!$this->all && [] === $this->tags) {
            return;
        }

        // "pages": only these changed; no page is known or something else changed too: "all"
        $scope = match (true) {
            !$this->all => 'tags',
            $this->global || [] === $this->pages => 'all',
            default => 'pages',
        };

        $payload = [
            'event' => self::EVENT,
            'all' => $this->all,
            'tags' => array_map('strval', array_keys($this->tags)),
            'occurred_at' => gmdate('c'),
            'scope' => $scope,
            'pages' => 'pages' === $scope ? array_values($this->pages) : [],
        ];
        $this->all = false;
        $this->global = false;
        $this->pages = [];
        $this->tags = [];

        foreach ($this->targets as $name => $target) {
            $this->send((string) $name, $target, $payload);
        }
    }

    /**
     * A worker handles many messages in one process: what a message changed goes out when it is done.
     */
    public function reset(): void
    {
        $this->notify();
    }

    /**
     * @param array{url: string, secret: string, timeout: float|int} $target
     * @param array<string, mixed>                                   $payload
     */
    private function send(string $name, array $target, array $payload): void
    {
        try {
            $event = new NotificationPayloadEvent($name, $payload);
            $this->dispatcher->dispatch($event);

            $body = json_encode($event->getPayload(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $timestamp = (string) time();

            $response = $this->client->request('POST', $target['url'], [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'X-Hgabka-Timestamp' => $timestamp,
                    'X-Hgabka-Signature' => 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $target['secret']),
                ],
                'body' => $body,
                'timeout' => (float) $target['timeout'],
                'max_duration' => (float) $target['timeout'] * 2,
            ]);

            if ($response->getStatusCode() >= 400) {
                $this->logger?->error('The "{target}" notification target answered with {status}.', ['target' => $name, 'status' => $response->getStatusCode()]);
            }
        } catch (Throwable $e) {
            // the content is saved, the cache is empty: an unreachable target must not break anything
            $this->logger?->error('The "{target}" notification target could not be reached.', ['target' => $name, 'exception' => $e]);
        }
    }
}
