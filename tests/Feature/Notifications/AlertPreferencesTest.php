<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Notifications;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Events\CollectingUserData;
use Datalogix\Guardian\Events\ForgettingUserData;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianDevices\DevicesPlugin;
use Datalogix\GuardianDevices\Enums\DeviceAccountEvent;
use Datalogix\GuardianNotifications\Actions\SaveAlertPreferences;
use Datalogix\GuardianNotifications\Framework\Livewire\Pages\AlertPreferences as AlertPreferencesPage;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Support\Auth\AlertPreferences;
use Datalogix\GuardianNotifications\Tests\Concerns\RunsAlertPreferencesMigration;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(RunsAlertPreferencesMigration::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(DevicesPlugin::make())->plugin(NotificationsPlugin::make(also: ['logged_in_from_new_device', 'logged_out_everywhere'], alertPreferences: true))]);
});

beforeEach(function () {
    Notification::fake();
});

function mute(User $user, array $enabled = []): void
{
    test()->actingAs($user);
    app(SaveAlertPreferences::class)($user, $enabled);
}

test('the page lists the optional alerts the fortress sends', function () {
    $this->actingAs($this->createUser());

    expect(array_keys(NotificationsPlugin::get()->getOptionalAlerts()))->toBe([DeviceAccountEvent::LoggedInFromNewDevice->value, AccountEvent::LoggedOutEverywhere->value]);
    expect(array_column(Guardian::getAuthenticatedPages(), 'page'))->toContain('alert-preferences');
    $this->get('/account/alerts')->assertOk()->assertSee('guardian test page: alert-preferences logged_in_from_new_device,logged_out_everywhere');
})->group('livewire');

test('a muted alert is not sent', function () {
    $user = $this->createUser();
    mute($user, [AccountEvent::LoggedOutEverywhere->value => true]);

    Guardian::recordAccountEvent($user, DeviceAccountEvent::LoggedInFromNewDevice);
    Guardian::recordAccountEvent($user, AccountEvent::LoggedOutEverywhere);

    Notification::assertSentToTimes($user, SecurityAlertNotification::class, 1);
    Notification::assertSentTo($user, SecurityAlertNotification::class, fn ($notification) => $notification->event === AccountEvent::LoggedOutEverywhere);
});

test('an alert that is not optional always comes', function () {
    $user = $this->createUser();
    mute($user);
    app(SaveAlertPreferences::class)($user, [AccountEvent::PasswordChanged->value => false]);

    Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);

    Notification::assertSentTo($user, SecurityAlertNotification::class, fn ($notification) => $notification->event === AccountEvent::PasswordChanged);
});

test('turning one back on sends it again', function () {
    $user = $this->createUser();
    mute($user);
    app(SaveAlertPreferences::class)($user, [DeviceAccountEvent::LoggedInFromNewDevice->value => true, AccountEvent::LoggedOutEverywhere->value => true]);

    Guardian::recordAccountEvent($user, DeviceAccountEvent::LoggedInFromNewDevice);

    Notification::assertSentTo($user, SecurityAlertNotification::class);
    expect(NotificationsPlugin::get()->getAlertPreferencesOf($user))->toBe([DeviceAccountEvent::LoggedInFromNewDevice->value => true, AccountEvent::LoggedOutEverywhere->value => true]);
});

test('the data export gets them and deleting the user forgets them', function () {
    $user = $this->createUser();
    mute($user);

    event($collecting = new CollectingUserData(Guardian::getDefaultFortress(), $user));
    expect($collecting->sections()['notifications']['muted_alerts'])->toBe([DeviceAccountEvent::LoggedInFromNewDevice->value, AccountEvent::LoggedOutEverywhere->value]);

    event(new ForgettingUserData($user));
    expect(app(AlertPreferences::class)->mutedBy($user))->toBe([]);
});

test('the livewire page saves them', function () {
    $user = $this->createUser();
    $this->actingAs($user);

    Livewire::test(AlertPreferencesPage::class)
        ->assertSet('enabled', [DeviceAccountEvent::LoggedInFromNewDevice->value => true, AccountEvent::LoggedOutEverywhere->value => true])
        ->set('enabled.'.DeviceAccountEvent::LoggedInFromNewDevice->value, false)
        ->call('submit');

    expect(NotificationsPlugin::get()->getAlertPreferencesOf($user)[DeviceAccountEvent::LoggedInFromNewDevice->value])->toBeFalse();
})->group('livewire');

test('the preferences are kept for one request', function () {
    $preferences = app(AlertPreferences::class);

    expect(app(AlertPreferences::class))->toBe($preferences);

    $this->app->forgetScopedInstances();

    expect(app(AlertPreferences::class))->not->toBe($preferences);
});

test('nothing is muted before the table is created', function () {
    Schema::drop(app(AlertPreferences::class)->table());

    expect((new AlertPreferences)->mutedBy($this->createUser()))->toBe([]);
});

test('the livewire page saves nothing without a user', function () {
    Livewire::test(AlertPreferencesPage::class)
        ->assertSet('enabled', [])
        ->call('submit')
        ->assertNoRedirect();
})->group('livewire');
