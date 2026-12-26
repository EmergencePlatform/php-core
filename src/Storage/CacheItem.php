<?php

namespace Emergence\Storage;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Psr\Cache\CacheItemInterface;

/**
 * PSR-6 item for CacheItemPool
 */
final class CacheItem implements CacheItemInterface
{
    private ?int $expiresAt = null;

    public function __construct(private readonly string $key, private bool $isHit = false, private mixed $value = null)
    {
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function get(): mixed
    {
        return $this->isHit ? $this->value : null;
    }

    public function isHit(): bool
    {
        return $this->isHit;
    }

    public function set(mixed $value): static
    {
        $this->value = $value;
        $this->isHit = true;

        return $this;
    }

    public function expiresAt(?DateTimeInterface $expiration): static
    {
        $this->expiresAt = $expiration?->getTimestamp();

        return $this;
    }

    public function expiresAfter(int|DateInterval|null $time): static
    {
        if ($time instanceof DateInterval) {
            $this->expiresAt = (new DateTimeImmutable())->add($time)->getTimestamp();
        } elseif (is_int($time)) {
            $this->expiresAt = time() + $time;
        } else {
            $this->expiresAt = null;
        }

        return $this;
    }

    /**
     * Seconds left to live, 0 for no expiry, null when already expired
     */
    public function getTtl(): ?int
    {
        if ($this->expiresAt === null) {
            return 0;
        }

        $ttl = $this->expiresAt - time();

        return $ttl > 0 ? $ttl : null;
    }
}
