<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Notifications;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianDevices\DevicesPlugin;
use Datalogix\GuardianDevices\Enums\DeviceAccountEvent;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\Concerns\RunsAlertPreferencesMigration;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(RunsAlertPreferencesMigration::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(DevicesPlugin::make())->plugin(NotificationsPlugin::make(also: ['logged_in_from_new_device']))]);
});

beforeEach(function () {
    Notification::fake();
});

test('without the page nothing is muted', function () {
    $user = $this->createUser();

    expect(NotificationsPlugin::get()->getAlertPreferencesUrl())->toBeNull();
    expect(array_column(Guardian::getAuthenticatedPages(), 'page'))->not->toContain('alert-preferences');
    expect(NotificationsPlugin::get()->isMutedBy($user, DeviceAccountEvent::LoggedInFromNewDevice))->toBeFalse();
});
