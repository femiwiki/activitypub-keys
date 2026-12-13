<?php

declare(strict_types=1);

namespace Femiwiki\ActivityPubKeys;

/**
 * The origin of an https URL
 */
final class Origin
{
    /**
     * Whether two https URLs have the same host and port.
     */
    public static function same(string $a, string $b): bool
    {
        $origin = self::of($a);
        return $origin !== null && $origin === self::of($b);
    }

    /**
     * The host and port of an https URL, or null if it is not one.
     */
    public static function of(string $url): ?string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || ($parts['host'] ?? null) === null) {
            return null;
        }
        return strtolower($parts['host']) . ':' . ($parts['port'] ?? 443);
    }
}
