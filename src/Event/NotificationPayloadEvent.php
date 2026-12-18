<?php

namespace Hgabka\HttpCacheBundle\Event;

/**
 * Dispatched before the notification of a target is sent: a listener can reshape the payload
 * (e.g. to the format the receiving application expects).
 */
final class NotificationPayloadEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        private readonly string $target,
        private array $payload,
    ) {
    }

    public function getTarget(): string
    {
        return $this->target;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function setPayload(array $payload): void
    {
        $this->payload = $payload;
    }
}
