<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Auth;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Exceptions\LoginException;
use Datalogix\Guardian\Fortress;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->login(maxAttemptsPerAccount: 3)->plugin(NotificationsPlugin::make())]);
});

beforeEach(function () {
    Notification::fake();
});

/**
 * Each one from another IP address, so the limit of each address never counts.
 */
function failFromManyAddresses(string $identifier, int $times): void
{
    for ($i = 1; $i <= $times; $i++) {
        app('request')->server->set('REMOTE_ADDR', "10.0.0.{$i}");

        try {
            app(Login::class)(['identifier' => $identifier, 'password' => 'wrong-password']);
        } catch (LoginException) {
        }
    }
}

test('the paused account tells its user once', function () {
    $user = $this->createUser(['email' => 'jane@example.com']);

    failFromManyAddresses('jane@example.com', 5);

    Notification::assertSentToTimes($user, SecurityAlertNotification::class, 1);
    Notification::assertSentTo($user, SecurityAlertNotification::class, fn ($notification) => $notification->event === AccountEvent::LoginPaused
        && $notification->details['count'] === 3);
});

test('made up logins tell nobody', function () {
    failFromManyAddresses('nobody@example.com', 5);

    Notification::assertNothingSent();
});
