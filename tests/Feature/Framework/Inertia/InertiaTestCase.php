<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Concerns\MakesInertiaRequests;
use Datalogix\GuardianDevices\DevicesPlugin;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\TestCase;

abstract class InertiaTestCase extends TestCase
{
    use MakesInertiaRequests;

    protected function fortresses(): array
    {
        return [Fortress::make()->inertia()->basic()->default()->plugin(DevicesPlugin::make())->plugin(NotificationsPlugin::make(also: ['logged_in_from_new_device', 'logged_out_everywhere'], alertPreferences: true))];
    }

    protected function packageMigrationPaths(): array
    {
        return [...parent::packageMigrationPaths(), dirname(__DIR__, 4).'/database/migrations/2026_01_01_000700_create_alert_preferences_table.php'];
    }
}
