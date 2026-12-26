<?php

namespace Emergence\Storage;

use Cache;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;

/**
 * PSR-6 pool over the framework's Cache class (APCu when it is enabled), so
 * a library cache such as a storage client's auth-token cache outlives the
 * request instead of being rebuilt, and refetched, on every one.
 *
 * Values live in this instance's cache only. Keys are namespaced per site by
 * Cache::localizeKey() and per pool by $namespace. clear() drops every key
 * the pool has written through this instance (tracked under an index key).
 */
class CacheItemPool implements CacheItemPoolInterface
{
    /** @var array<string,CacheItem> */
    private array $deferred = [];

    public function __construct(
        private readonly string $namespace = 'psr6'
    ) {
    }

    public function getItem($key): CacheItemInterface
    {
        $key = $this->validateKey($key);
        $value = Cache::fetch($this->cacheKey($key));

        return is_array($value) && array_key_exists('v', $value)
            ? new CacheItem($key, true, $value['v'])
            : new CacheItem($key);
    }

    /**
     * @param array<string> $keys
     *
     * @return iterable<string,CacheItemInterface>
     */
    public function getItems(array $keys = []): iterable
    {
        $items = [];

        foreach ($keys as $key) {
            $items[$key] = $this->getItem($key);
        }

        return $items;
    }

    public function hasItem($key): bool
    {
        return $this->getItem($key)->isHit();
    }

    public function clear(): bool
    {
        $this->deferred = [];

        $index = Cache::fetch($this->indexKey());
        if (is_array($index)) {
            foreach (array_keys($index) as $key) {
                Cache::delete($this->cacheKey((string) $key));
            }
        }

        Cache::delete($this->indexKey());

        return true;
    }

    public function deleteItem($key): bool
    {
        $key = $this->validateKey($key);
        unset($this->deferred[$key]);
        Cache::delete($this->cacheKey($key));

        return true;
    }

    /**
     * @param array<string> $keys
     */
    public function deleteItems(array $keys): bool
    {
        foreach ($keys as $key) {
            $this->deleteItem($key);
        }

        return true;
    }

    public function save(CacheItemInterface $item): bool
    {
        if (!$item instanceof CacheItem) {
            // foreign item: its expiry is not readable, keep it no longer than an hour
            $item = (new CacheItem($item->getKey()))->set($item->get())->expiresAfter(3600);
        }

        $ttl = $item->getTtl();

        if ($ttl === null) {
            // already expired
            return $this->deleteItem($item->getKey());
        }

        if (!Cache::store($this->cacheKey($item->getKey()), ['v' => $item->get()], $ttl)) {
            return false;
        }

        $index = Cache::fetch($this->indexKey());
        $index = is_array($index) ? $index : [];

        if (!isset($index[$item->getKey()])) {
            $index[$item->getKey()] = true;
            Cache::store($this->indexKey(), $index);
        }

        return true;
    }

    public function saveDeferred(CacheItemInterface $item): bool
    {
        $this->deferred[$item->getKey()] = $item instanceof CacheItem ? $item : (new CacheItem($item->getKey()))->set($item->get());

        return true;
    }

    public function commit(): bool
    {
        $saved = true;

        foreach ($this->deferred as $item) {
            $saved = $this->save($item) && $saved;
        }

        $this->deferred = [];

        return $saved;
    }

    private function cacheKey(string $key): string
    {
        return $this->namespace.'/'.$key;
    }

    private function indexKey(): string
    {
        return $this->namespace.'/.index';
    }

    /**
     * @param mixed $key
     */
    private function validateKey($key): string
    {
        if (!is_string($key) || $key === '' || preg_match('#[{}()/\\\\@:]#', $key)) {
            throw new CacheItemPoolException('invalid cache key');
        }

        return $key;
    }
}
