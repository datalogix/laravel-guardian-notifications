<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Notifications;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Actions\SignUp;
use Datalogix\Guardian\Fortress;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\TestCase;
use Datalogix\GuardianPluginKit\Enums\DeviceAccountEvent;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Datalogix\GuardianPluginKit\Testing\Fixtures\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpFoundation\Cookie;

class NewDeviceAlertTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->signUp()->emailVerification()->plugin(NotificationsPlugin::make(newDevice: true))];
    }

    protected function byDefault(): array
    {
        return [Fortress::make()->basic()->plugin(NotificationsPlugin::make())];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    protected function signIn(User $user): void
    {
        app(Login::class)(['login' => $user->email, 'password' => 'secret123']);
        $this->app['auth']->guard()->logout();
    }

    /**
     * Sends back the cookie queued by the last sign-in, like the browser would.
     */
    protected function fromTheSameBrowser(): void
    {
        $cookie = collect(app('cookie')->getQueuedCookies())->first(fn (Cookie $cookie) => str_ends_with($cookie->getName(), '_devices'));

        $this->app['request']->cookies->set($cookie->getName(), $cookie->getValue());
    }

    protected function assertNewDeviceAlerts(User $user, int $times): void
    {
        Notification::assertSentToTimes($user, SecurityAlertNotification::class, $times);

        if ($times > 0) {
            Notification::assertSentTo($user, SecurityAlertNotification::class, fn ($notification) => $notification->event === DeviceAccountEvent::NewDevice);
        }
    }

    public function test_a_sign_in_from_a_new_browser_alerts_the_user(): void
    {
        $user = $this->createUser(['password' => Hash::make('secret123')]);

        $this->signIn($user);

        $this->assertNewDeviceAlerts($user, 1);
    }

    public function test_a_sign_in_from_a_browser_the_user_signed_in_from_does_not(): void
    {
        $user = $this->createUser(['password' => Hash::make('secret123')]);

        $this->signIn($user);
        $this->fromTheSameBrowser();
        $this->signIn($user);

        $this->assertNewDeviceAlerts($user, 1);
    }

    public function test_the_browser_of_another_user_is_new_to_this_one(): void
    {
        $first = $this->createUser(['password' => Hash::make('secret123')]);
        $second = $this->createUser(['password' => Hash::make('secret123')]);

        $this->signIn($first);
        $this->fromTheSameBrowser();
        $this->signIn($second);
        $this->fromTheSameBrowser();
        $this->signIn($first);

        $this->assertNewDeviceAlerts($first, 1);
        $this->assertNewDeviceAlerts($second, 1);
    }

    public function test_signing_up_is_not_a_sign_in_from_a_new_device(): void
    {
        app(SignUp::class)([
            'name' => 'Jane',
            'login' => 'jane@example.com',
            'password' => 'Secret-password-123',
            'password_confirmation' => 'Secret-password-123',
        ]);

        Notification::assertNotSentTo(User::firstWhere('email', 'jane@example.com'), SecurityAlertNotification::class);
    }

    public function test_the_cookie_does_not_say_who_signed_in(): void
    {
        $user = $this->createUser(['password' => Hash::make('secret123')]);

        $this->signIn($user);

        $cookie = collect(app('cookie')->getQueuedCookies())->first(fn (Cookie $cookie) => str_ends_with($cookie->getName(), '_devices'));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{20}$/', $cookie->getValue());
    }

    #[WithFortresses('byDefault')]
    public function test_it_is_off_by_default(): void
    {
        $user = $this->createUser(['password' => Hash::make('secret123')]);

        $this->signIn($user);

        Notification::assertNothingSent();
        $this->assertEmpty(collect(app('cookie')->getQueuedCookies())->filter(fn (Cookie $cookie) => str_ends_with($cookie->getName(), '_devices')));
    }
}
