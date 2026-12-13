<?php

declare(strict_types=1);

namespace Femiwiki\ActivityPubKeys\Tests;

use RuntimeException;

/**
 * RSA key pairs for tests
 */
final class KeyPair
{
    /**
     * @return array{string, string} The private and the public key, in PEM
     */
    public static function generate(): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2_048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($key === false) {
            throw new RuntimeException('No key');
        }
        $private = null;
        openssl_pkey_export($key, $private);
        $details = openssl_pkey_get_details($key);
        $public = is_array($details) ? $details['key'] ?? null : null;
        if (!is_string($private) || !is_string($public)) {
            throw new RuntimeException('No key');
        }
        return [$private, $public];
    }
}
