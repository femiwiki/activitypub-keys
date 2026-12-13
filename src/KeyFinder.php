<?php

declare(strict_types=1);

namespace Femiwiki\ActivityPubKeys;

/**
 * Finds a remote actor's public key and confirms its owner: the key came from the owner's own
 * document, or else the owner, on the same host as the key, lists the same key.
 */
final class KeyFinder
{
    public function __construct(
        private readonly DocumentFetcher $fetcher,
    ) {}

    /**
     * The key with that id, fetched, if its owner is confirmed.
     *
     * @return null|array{pem: string, owner: string}
     */
    public function find(string $keyId): ?array
    {
        $url = explode('#', $keyId, limit: 2)[0];
        $document = $this->fetcher->fetch($keyId);
        $key = KeyDocuments::findKey($document, $keyId);
        if ($key === null) {
            return null;
        }
        $owner = $key['owner'];
        if ($owner === $url) {
            return self::idOf($document) === $owner ? $key : null;
        }
        if (!Origin::same($url, $owner)) {
            return null;
        }
        $actor = $this->fetcher->fetch($owner);
        if (self::idOf($actor) !== $owner || !is_array($actor) || ($actor['publicKey'] ?? null) === null) {
            return null;
        }
        return KeyDocuments::findKey($actor, $keyId) === $key ? $key : null;
    }

    /**
     * The id of a JSON document, if it has one.
     */
    private static function idOf(mixed $document): mixed
    {
        return is_array($document) ? $document['id'] ?? null : null;
    }
}
