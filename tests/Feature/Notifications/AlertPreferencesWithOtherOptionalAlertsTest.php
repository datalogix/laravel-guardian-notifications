<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Notifications;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Fortress;
use Datalogix\GuardianDevices\DevicesPlugin;
use Datalogix\GuardianDevices\Enums\DeviceAccountEvent;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\Concerns\RunsAlertPreferencesMigration;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(RunsAlertPreferencesMigration::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(DevicesPlugin::make())->plugin(NotificationsPlugin::make(also: ['logged_in_from_new_device'], alertPreferences: true, optionalAlerts: [AccountEvent::PasswordChanged, 'logged_in_from_new_device']))]);
});

beforeEach(function () {
    Notification::fake();
});

test('the optional alerts are given by case or value', function () {
    expect(array_keys(NotificationsPlugin::get()->getOptionalAlerts()))->toBe([AccountEvent::PasswordChanged->value, DeviceAccountEvent::LoggedInFromNewDevice->value]);
});
