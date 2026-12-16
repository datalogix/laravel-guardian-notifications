<?php

namespace Datalogix\GuardianNotifications\Actions;

use Datalogix\Guardian\Actions\Concerns\HasRateLimiter;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianNotifications\Exceptions\AlertPreferencesException;
use Datalogix\GuardianNotifications\Exceptions\NotificationsPasswordConfirmationException;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Support\Auth\AlertPreferences;
use Illuminate\Database\Eloquent\Model;

/**
 * `enabled` tells, by value, which optional alerts the user still gets: the others are turned off. It needs the
 * password confirmed recently.
 */
class SaveAlertPreferences
{
    use HasRateLimiter;

    /**
     * @param  array<string, mixed>  $enabled
     */
    public function __invoke(Model $user, array $enabled): void
    {
        if (! Guardian::passwordWasRecentlyConfirmed()) {
            throw NotificationsPasswordConfirmationException::requiredForSavingAlertPreferences();
        }

        $plugin = NotificationsPlugin::get();

        $this->reserveAttempt(
            $this->throttleKey(UserAttributes::keyOf($user), includeIp: false),
            $plugin->getAlertPreferencesFeature()->getMaxAttempts(),
            fn (int $seconds): never => throw AlertPreferencesException::rateLimited($seconds),
        );

        $optional = array_keys($plugin->getOptionalAlerts());
        $muted = array_values(array_filter($optional, fn (string $event): bool => ! filter_var($enabled[$event] ?? false, FILTER_VALIDATE_BOOL)));

        app(AlertPreferences::class)->save($user, $muted, $optional);
    }
}
