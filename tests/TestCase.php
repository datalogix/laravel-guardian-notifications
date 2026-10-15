<?php

namespace Datalogix\GuardianNotifications\Tests;

use Datalogix\GuardianNotifications\NotificationsServiceProvider;
use Datalogix\GuardianPluginKit\Testing\TestCase as GuardianTestCase;

/**
 * Guardian's own test case, with the plugin installed.
 */
abstract class TestCase extends GuardianTestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), NotificationsServiceProvider::class];
    }
}
