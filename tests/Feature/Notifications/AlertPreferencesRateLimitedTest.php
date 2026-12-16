<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Notifications;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianDevices\DevicesPlugin;
use Datalogix\GuardianDevices\Enums\DeviceAccountEvent;
use Datalogix\GuardianNotifications\Framework\Livewire\Pages\AlertPreferences as AlertPreferencesPage;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\Concerns\RunsAlertPreferencesMigration;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire');

uses(RunsAlertPreferencesMigration::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(DevicesPlugin::make())->plugin(NotificationsPlugin::make(also: ['logged_in_from_new_device'], alertPreferences: true, alertPreferencesMaxAttempts: 1))]);
});

beforeEach(function () {
    Notification::fake();
});

test('the livewire page is rate limited', function () {
    $user = $this->createUser();
    $this->actingAs($user);
    Guardian::markPasswordConfirmed();

    Livewire::test(AlertPreferencesPage::class)->call('submit');

    Livewire::test(AlertPreferencesPage::class)
        ->set('enabled.'.DeviceAccountEvent::LoggedInFromNewDevice->value, false)
        ->call('submit')
        ->assertNoRedirect();

    expect(NotificationsPlugin::get()->getAlertPreferencesOf($user)[DeviceAccountEvent::LoggedInFromNewDevice->value])->toBeTrue();
});
