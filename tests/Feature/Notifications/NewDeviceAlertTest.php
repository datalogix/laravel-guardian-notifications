<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Notifications;

use Datalogix\Guardian\Actions\Register;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianDevices\DevicesPlugin;
use Datalogix\GuardianDevices\Enums\DeviceAccountEvent;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\Concerns\LogsInWithPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpFoundation\Cookie;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(LogsInWithPassword::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->registration()->emailVerification()->plugin(DevicesPlugin::make())->plugin(NotificationsPlugin::make(also: ['logged_in_from_new_device']))]);
});

beforeEach(function () {
    Notification::fake();
});

/**
 * Sends back the cookie queued by the last login, like the browser would.
 */
function fromTheSameBrowser(): void
{
    $cookie = collect(app('cookie')->getQueuedCookies())->first(fn (Cookie $cookie) => str_ends_with($cookie->getName(), '_devices'));

    app('request')->cookies->set($cookie->getName(), $cookie->getValue());
}

function assertNewDeviceAlerts(User $user, int $times): void
{
    Notification::assertSentToTimes($user, SecurityAlertNotification::class, $times);

    if ($times > 0) {
        Notification::assertSentTo($user, SecurityAlertNotification::class, fn ($notification) => $notification->event === DeviceAccountEvent::LoggedInFromNewDevice);
    }
}

test('a login from a new browser alerts the user', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    $this->logIn($user);

    assertNewDeviceAlerts($user, 1);
});

test('a login from a browser the user logged in from does not', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    $this->logIn($user);
    fromTheSameBrowser();
    $this->logIn($user);

    assertNewDeviceAlerts($user, 1);
});

test('the browser of another user is new to this one', function () {
    $first = $this->createUser(['password' => Hash::make('secret123')]);
    $second = $this->createUser(['password' => Hash::make('secret123')]);

    $this->logIn($first);
    fromTheSameBrowser();
    $this->logIn($second);
    fromTheSameBrowser();
    $this->logIn($first);

    assertNewDeviceAlerts($first, 1);
    assertNewDeviceAlerts($second, 1);
});

test('registering is not a login from a new device', function () {
    app(Register::class)([
        'name' => 'Jane',
        'identifier' => 'jane@example.com',
        'password' => 'Secret-password-123',
        'password_confirmation' => 'Secret-password-123',
    ]);

    Notification::assertNotSentTo(User::firstWhere('email', 'jane@example.com'), SecurityAlertNotification::class);
});

test('the cookie does not say who logged in', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    $this->logIn($user);

    $cookie = collect(app('cookie')->getQueuedCookies())->first(fn (Cookie $cookie) => str_ends_with($cookie->getName(), '_devices'));
    expect($cookie->getValue())->toMatch('/^[0-9a-f]{20}$/');
});
