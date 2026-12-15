<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Notifications;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianDevices\DevicesPlugin;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\Concerns\RunsAlertPreferencesMigration;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(RunsAlertPreferencesMigration::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(DevicesPlugin::make())->plugin(NotificationsPlugin::make(also: ['logged_in_from_new_device'], alertPreferencesAliases: ['account/notifications']))]);
});

test('an alias given before the plugin is added redirects to the page', function () {
    $this->actingAs($this->createUser());

    $this->get('/account/notifications')->assertStatus(307)->assertRedirect(url('/account/alerts'));
});
