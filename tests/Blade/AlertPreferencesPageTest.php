<?php

namespace Datalogix\GuardianNotifications\Tests\Blade;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianDevices\DevicesPlugin;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\Concerns\RunsAlertPreferencesMigration;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire');

uses(RunsAlertPreferencesMigration::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->default()->emailVerification(isRequired: false)->plugin(DevicesPlugin::make())->plugin(NotificationsPlugin::make(also: ['logged_in_from_new_device'], alertPreferences: true))]);
});

test('the alert preferences page', function () {
    $this->actingAs($this->createUser(['email_verified_at' => now()]));
    Guardian::markPasswordConfirmed();

    $this->assertRendersInBothLanguages(fn () => $this->get('/account/alerts'), [
        'Security alerts',
        'Choose which of these alerts you get. The others always come.',
        'Save',
    ]);

    // A checkbox for each optional alert.
    $this->get('/account/alerts')->assertSee('name="enabled.', false)->assertSee('wire:model="enabled.', false);
});

test('the slots are placed like those of the inertia page', function () {
    $this->actingAs($this->createUser(['email_verified_at' => now()]));
    Guardian::markPasswordConfirmed();
    Guardian::getCurrentOrDefaultFortress()
        ->slot('alert-preferences.before', 'before', livewire: fn () => '<p>slot: before</p>')
        ->slot('alert-preferences.after', 'after', livewire: fn () => '<p>slot: after</p>');

    $this->get('/account/alerts')->assertOk()->assertSeeInOrder([
        'Choose which of these alerts you get. The others always come.',
        'slot: before',
        'type="submit"',
        'slot: after',
    ], false);
});
