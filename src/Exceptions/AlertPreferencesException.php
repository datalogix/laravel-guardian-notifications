<?php

namespace Datalogix\GuardianNotifications\Exceptions;

use Datalogix\Guardian\Exceptions\Concerns\HasRateLimitedMessage;
use Illuminate\Validation\ValidationException;

class AlertPreferencesException extends ValidationException
{
    use HasRateLimitedMessage;

    public static function rateLimited(int $seconds): static
    {
        return static::withRateLimitedMessage('enabled', $seconds);
    }
}
