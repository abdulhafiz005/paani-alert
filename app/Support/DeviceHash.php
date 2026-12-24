<?php

namespace App\Support;

use Illuminate\Http\Request;

class DeviceHash
{
    public const string HEADER_NAME = 'X-Device-Id';

    public const string COOKIE_NAME = 'paani_device';

    /**
     * Derive a privacy-preserving 64-character HMAC-SHA256 device hash from the request.
     */
    public static function fromRequest(Request $request): string
    {
        $identifier = $request->header(self::HEADER_NAME);

        if (! is_string($identifier) || trim($identifier) === '') {
            $cookie = $request->cookie(self::COOKIE_NAME);
            $identifier = is_string($cookie) && trim($cookie) !== '' ? $cookie : null;
        }

        if ($identifier === null) {
            $identifier = ($request->ip() ?? 'unknown').'|'.($request->userAgent() ?? 'unknown');
        }

        return self::make(trim($identifier));
    }

    /**
     * Derive a privacy-preserving 64-character HMAC-SHA256 hash of the client IP address.
     */
    public static function ipFromRequest(Request $request): string
    {
        return self::makeIp($request->ip() ?? 'unknown');
    }

    /**
     * Hash a raw device identifier using the application key.
     */
    public static function make(string $identifier): string
    {
        return hash_hmac('sha256', $identifier, (string) config('app.key'));
    }

    /**
     * Hash a raw IP address with a domain prefix so it cannot collide with device hashes.
     */
    public static function makeIp(string $ip): string
    {
        return hash_hmac('sha256', 'ip:'.trim($ip), (string) config('app.key'));
    }
}
