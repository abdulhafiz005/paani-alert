<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Unguessable bearer tokens for private tanker member and driver links.
 *
 * Only the SHA-256 hash is stored, so a database leak does not reveal working links.
 */
class TankerToken
{
    public const int LENGTH = 48;

    public const string ROUTE_PATTERN = '[A-Za-z0-9]{48}';

    /**
     * Generate a new random token and its storable hash.
     *
     * @return array{token: string, hash: string}
     */
    public static function generate(): array
    {
        $token = Str::random(self::LENGTH);

        return ['token' => $token, 'hash' => self::hash($token)];
    }

    /**
     * Hash a plain token for storage or lookup.
     */
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
