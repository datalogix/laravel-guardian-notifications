<?php

namespace Datalogix\GuardianNotifications\Tests\Concerns;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianNotifications\NotificationsPlugin;

trait MakesAlertOnlyFortresses
{
    /**
     * Without the e-mails of the password reset, only the alerts may send one.
     *
     * @return array<int, Fortress>
     */
    public function onlyAlerts(NotificationsPlugin $plugin): array
    {
        return [Fortress::make()->basic()->passwordReset(forgotPasswordRouteAction: false, resetPasswordRouteAction: false)->plugin($plugin)];
    }
}
