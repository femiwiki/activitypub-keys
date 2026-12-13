<?php

declare(strict_types=1);

namespace Femiwiki\ActivityPubKeys;

/**
 * Reads public keys out of ActivityPub documents
 */
final class KeyDocuments
{
    /**
     * The key with that id in an actor document or a key document. Its owner is not checked.
     *
     * @return null|array{pem: string, owner: string}
     */
    public static function findKey(mixed $document, string $keyId): ?array
    {
        if (!is_array($document)) {
            return null;
        }
        $keys = $document['publicKey'] ?? $document;
        $keys = is_array($keys) && array_is_list($keys) ? $keys : [$keys];
        foreach ($keys as $key) {
            if (!is_array($key) || ($key['id'] ?? null) !== $keyId) {
                continue;
            }
            $pem = $key['publicKeyPem'] ?? null;
            $owner = $key['owner'] ?? null;
            if (is_string($pem) && is_string($owner)) {
                return ['pem' => $pem, 'owner' => $owner];
            }
        }
        return null;
    }
}
