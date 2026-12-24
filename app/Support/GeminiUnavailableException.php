<?php

namespace App\Support;

use RuntimeException;

/**
 * Gemini could not give a usable answer. The message never contains the user's text.
 */
class GeminiUnavailableException extends RuntimeException
{
    public const string NOT_CONFIGURED = 'not_configured';

    public const string TIMEOUT = 'timeout';

    public const string REQUEST_FAILED = 'request_failed';

    public const string BLOCKED = 'blocked';

    public const string MALFORMED = 'malformed';

    public function __construct(public readonly string $reason)
    {
        parent::__construct("Gemini interpretation unavailable: {$reason}.");
    }
}
