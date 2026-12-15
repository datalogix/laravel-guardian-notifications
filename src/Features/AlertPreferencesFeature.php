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
        $this->registerPageRoute($this->getRouteSlug(), $this->fortress->getAuthenticatedMiddleware());
    }
}
