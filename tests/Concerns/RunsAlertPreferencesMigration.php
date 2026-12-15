<?php

namespace Datalogix\GuardianNotifications\Tests\Concerns;

trait RunsAlertPreferencesMigration
{
    protected function packageMigrationPaths(): array
    {
        return [...parent::packageMigrationPaths(), dirname(__DIR__, 2).'/database/migrations/2026_01_01_000700_create_alert_preferences_table.php'];
    }
}
