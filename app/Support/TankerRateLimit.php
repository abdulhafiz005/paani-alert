<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Hourly per-device and per-IP limits for starting and joining tanker groups.
 *
 * Limits are reported as a validation error on the "form" key instead of a bare 429 so
 * the Inertia form can show the message (or its Urdu translation) in place.
 */
class TankerRateLimit
{
    public const string ERROR_KEY = 'form';

    /**
     * Throw when the device or network has used up its hourly allowance, otherwise count this attempt.
     *
     * @param  'create'|'join'  $action
     *
     * @throws ValidationException
     */
    public static function attempt(Request $request, string $action): void
    {
        $deviceKey = "tanker:{$action}:device:".DeviceHash::fromRequest($request);
        $ipKey = "tanker:{$action}:ip:".DeviceHash::ipFromRequest($request);
        $deviceLimit = max(1, (int) config("paani.tanker.rate_limits.{$action}_per_device_per_hour"));
        $ipLimit = max(1, (int) config("paani.tanker.rate_limits.{$action}_per_ip_per_hour"));

        if (RateLimiter::tooManyAttempts($deviceKey, $deviceLimit) || RateLimiter::tooManyAttempts($ipKey, $ipLimit)) {
            $minutes = (int) ceil(max(RateLimiter::availableIn($deviceKey), RateLimiter::availableIn($ipKey)) / 60);

            throw ValidationException::withMessages([
                self::ERROR_KEY => "Too many attempts from this phone or network. Please try again in {$minutes} minutes.",
            ]);
        }

        RateLimiter::hit($deviceKey, 3600);
        RateLimiter::hit($ipKey, 3600);
    }
}
