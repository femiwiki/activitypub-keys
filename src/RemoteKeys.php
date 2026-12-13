<?php

declare(strict_types=1);

namespace Femiwiki\ActivityPubKeys;

use Psr\SimpleCache\CacheInterface;

/**
 * Fetches and caches remote actors' public keys. A key is taken only when KeyFinder confirms
 * its owner.
 */
class RemoteKeys
{
    private const CACHE_PREFIX = 'http-signatures.remote-key.';

    private const REFRESH_PREFIX = 'http-signatures.remote-key-refresh.';

    private readonly KeyFinder $finder;

    /** Whether the last getKey() fetched the key rather than read it from the cache */
    private bool $keyFetched = false;

    /**
     * @param DocumentFetcher $fetcher
     * @param CacheInterface $cache
     * @param int $ttl Seconds a fetched key is kept
     * @param int $missTtl Seconds a key that could not be fetched is not asked for again, and
     *  the least time between two fetches of a cached key that failed to verify a signature
     */
    public function __construct(
        DocumentFetcher $fetcher,
        private readonly CacheInterface $cache,
        private readonly int $ttl = 86_400,
        private readonly int $missTtl = 300,
    ) {
        $this->finder = new KeyFinder($fetcher);
    }

    /**
     * The key with that id fetched again in place of the cached one, for a signature it did not
     * verify, or null if it was fetched just now or was fetched again a while ago.
     *
     * @return null|array{pem: string, owner: string}
     */
    public function retryKey(string $keyId): ?array
    {
        if ($this->keyFetched || !$this->mayRefresh($keyId)) {
            return null;
        }
        return $this->refreshKey($keyId);
    }

    /**
     * The key with that id, from the cache or else fetched.
     *
     * @return null|array{pem: string, owner: string}
     */
    public function getKey(string $keyId): ?array
    {
        $this->keyFetched = false;
        $cached = $this->cache->get(self::CACHE_PREFIX . sha1($keyId));
        if ($cached === []) {
            return null;
        }
        return self::toKey($cached) ?? $this->refreshKey($keyId);
    }

    /**
     * The key with that id, fetched in place of the cached one, for a remote that changed it.
     *
     * @return null|array{pem: string, owner: string}
     */
    public function refreshKey(string $keyId): ?array
    {
        $this->keyFetched = true;
        $key = $this->finder->find($keyId);
        // A miss is cached as an empty array, since some caches cannot store false or null
        $this->cache->set(self::CACHE_PREFIX . sha1($keyId), $key ?? [], $key !== null ? $this->ttl : $this->missTtl);
        return $key;
    }

    /**
     * Drops a cached key, for an actor that was deleted.
     */
    public function forget(string $keyId): void
    {
        $this->cache->delete(self::CACHE_PREFIX . sha1($keyId));
    }

    /**
     * Whether a key may be fetched again in place of the cached one, which is allowed once per
     * miss TTL, so bad signatures with the key id do not make a fetch each.
     */
    private function mayRefresh(string $keyId): bool
    {
        $cacheKey = self::REFRESH_PREFIX . sha1($keyId);
        if ($this->cache->get($cacheKey) !== null) {
            return false;
        }
        $this->cache->set($cacheKey, 1, $this->missTtl);
        return true;
    }

    /**
     * The key as it is cached, or null if the value is not one.
     *
     * @return null|array{pem: string, owner: string}
     */
    private static function toKey(mixed $value): ?array
    {
        if (!is_array($value) || !is_string($value['pem'] ?? null) || !is_string($value['owner'] ?? null)) {
            return null;
        }
        return ['pem' => $value['pem'], 'owner' => $value['owner']];
    }
}
