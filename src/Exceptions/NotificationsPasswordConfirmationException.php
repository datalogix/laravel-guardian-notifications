<?php

namespace Datalogix\GuardianNotifications\Exceptions;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;

class NotificationsPasswordConfirmationException extends PasswordConfirmationException
{
    public static function requiredForSavingAlertPreferences(): static
    {
        return static::withMessages([
            'password' => [__('Please confirm your password before changing your security alerts.')],
        ]);
    }
}
