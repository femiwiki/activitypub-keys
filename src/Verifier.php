<?php

declare(strict_types=1);

namespace Femiwiki\ActivityPubKeys;

use Femiwiki\HttpSignatures\Signature;

/**
 * Verifies signed requests with remote actors' public keys
 */
class Verifier
{
    public function __construct(
        private readonly RemoteKeys $keys,
    ) {}

    /**
     * The actor id that signed the request, or null if the signature is not good.
     *
     * @param string $method
     * @param string $target The path and query the sender signed
     * @param array<string, string> $headers Keyed by lower-case name
     * @param string $body
     * @param null|int $now Unix time
     * @return null|string
     */
    public function verify(string $method, string $target, array $headers, string $body, ?int $now = null): ?string
    {
        $signature = Signature::parse($headers['signature'] ?? '');
        if ($signature === null || $signature->check($method, $headers, $body, $now ?? time()) !== null) {
            return null;
        }
        $key = $this->keys->getKey($signature->keyId);
        if ($key === null) {
            return null;
        }
        if ($signature->verify($method, $target, $headers, $key['pem'])) {
            return $key['owner'];
        }
        // A key read from the cache may be one the remote has since replaced
        $key = $this->keys->retryKey($signature->keyId);
        return $key !== null && $signature->verify($method, $target, $headers, $key['pem']) ? $key['owner'] : null;
    }
}
