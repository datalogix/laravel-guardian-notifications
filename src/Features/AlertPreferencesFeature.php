<?php

namespace Datalogix\GuardianNotifications\Features;

use Datalogix\Guardian\Features\Feature;
use Datalogix\GuardianNotifications\Http\Responses\AlertPreferencesResponse;

class AlertPreferencesFeature extends Feature
{
    protected function defaultRouteSlug(): string
    {
        return 'account/alerts';
    }

    protected function defaultRouteName(): string
    {
        return 'auth.account.alerts';
    }

    protected function defaultResponse(): string
    {
        return AlertPreferencesResponse::class;
    }

    protected function defaultMaxAttempts(): int|false
    {
        return 10;
    }

    public function usesAuthenticatedLayout(): bool
    {
        return true;
    }

    protected function page(): string
    {
        return 'alert-preferences';
    }

    public function registerRoutes(): void
    {
        // The password is confirmed before the page too, not only by the action on submit: turning an alert off
        // must not be the first thing someone in a stolen session does, unseen.
        $this->registerPageRoute($this->getRouteSlug(), array_filter([...$this->fortress->getAuthenticatedMiddleware(), $this->fortress->getPasswordConfirmationMiddleware()]));
    }
}
