<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Auth;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Exceptions\LoginException;
use Datalogix\Guardian\Fortress;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\TestCase;
use Illuminate\Support\Facades\Notification;

class AccountLoginLimitTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->login(maxAttemptsPerAccount: 3)->plugin(NotificationsPlugin::make())];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    /**
     * Each one from another IP address, so the limit of each address never counts.
     */
    protected function failFromManyAddresses(string $login, int $times): void
    {
        for ($i = 1; $i <= $times; $i++) {
            $this->app['request']->server->set('REMOTE_ADDR', "10.0.0.{$i}");

            try {
                app(Login::class)(['login' => $login, 'password' => 'wrong-password']);
            } catch (LoginException) {
            }
        }
    }

    public function test_the_paused_account_tells_its_user_once(): void
    {
        $user = $this->createUser(['email' => 'jane@example.com']);

        $this->failFromManyAddresses('jane@example.com', 5);

        Notification::assertSentToTimes($user, SecurityAlertNotification::class, 1);
        Notification::assertSentTo($user, SecurityAlertNotification::class, fn ($notification) => $notification->event === AccountEvent::LoginFailures
            && $notification->details['count'] === 3);
    }

    public function test_made_up_logins_tell_nobody(): void
    {
        $this->failFromManyAddresses('nobody@example.com', 5);

        Notification::assertNothingSent();
    }
}
