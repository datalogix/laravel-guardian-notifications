<?php

namespace Datalogix\GuardianNotifications\Tests\Feature;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\Concerns\MakesAlertOnlyFortresses;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MakesAlertOnlyFortresses::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => $this->onlyAlerts(NotificationsPlugin::make(only: [])));
});

test('with every alert off nothing sends emails', function () {
    expect(Guardian::getDefaultFortress()->sendsEmails())->toBeFalse();
});
