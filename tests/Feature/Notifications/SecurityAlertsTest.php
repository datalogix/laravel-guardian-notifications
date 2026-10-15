<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Notifications;

use Datalogix\Guardian\Actions\ResetPassword;
use Datalogix\Guardian\Contracts\SecurityEventType;
use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\EventTypes;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\Fixtures\CustomSecurityAlertNotification;
use Datalogix\GuardianNotifications\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Fixtures\Enums\RecoveryAddressAccountEvent;
use Datalogix\GuardianPluginKit\Testing\Fixtures\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use RuntimeException;

class SecurityAlertsTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(NotificationsPlugin::make())];
    }

    protected function assertAlerted(User $user, SecurityEventType $event, int $times = 1): void
    {
        Notification::assertSentToTimes($user, SecurityAlertNotification::class, $times);
        Notification::assertSentTo($user, SecurityAlertNotification::class, fn (SecurityAlertNotification $notification) => $notification->event === $event);
    }

    public function test_resetting_the_password_alerts_the_user(): void
    {
        Notification::fake();
        $user = $this->createUser();

        app(ResetPassword::class)([
            'token' => Password::broker()->createToken($user),
            'login' => $user->email,
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

        $this->assertAlerted($user, AccountEvent::PasswordReset);
    }

    public function test_users_without_an_email_are_skipped(): void
    {
        Notification::fake();
        $user = $this->createUser(['email' => '']);

        Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);

        Notification::assertNothingSent();
    }

    public function test_the_address_given_gets_the_mail_in_place_of_the_user(): void
    {
        Notification::fake();
        $user = $this->createUser(['email' => '']);

        Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged, mailTo: 'old@example.com');

        Notification::assertNotSentTo($user, SecurityAlertNotification::class);
        Notification::assertSentOnDemand(SecurityAlertNotification::class, fn (SecurityAlertNotification $notification, array $channels, object $notifiable) => $notifiable->routes['mail'] === 'old@example.com'
            && $notification->event === AccountEvent::PasswordChanged);
    }

    public function test_an_application_can_bind_its_own_notification(): void
    {
        Notification::fake();
        $this->app->bind(SecurityAlertNotification::class, CustomSecurityAlertNotification::class);
        $user = $this->createUser();

        Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);

        Notification::assertSentTo($user, CustomSecurityAlertNotification::class, function (CustomSecurityAlertNotification $notification) use ($user) {
            return $notification->event === AccountEvent::PasswordChanged
                && $notification->forgotPasswordUrl === Guardian::getForgotPasswordFeature()->getUrl()
                && filled($notification->details['time'] ?? null)
                && $notification->toMail($user)->subject === '[Acme] '.__('Your password was changed');
        });
    }

    public function test_a_bound_notification_still_skips_users_without_an_email(): void
    {
        Notification::fake();
        $this->app->bind(SecurityAlertNotification::class, CustomSecurityAlertNotification::class);

        Guardian::recordAccountEvent($this->createUser(['email' => '']), AccountEvent::PasswordChanged);

        Notification::assertNothingSent();
    }

    public function test_a_turned_off_security_event_sends_nothing(): void
    {
        Notification::fake();
        NotificationsPlugin::get()->alert(AccountEvent::PasswordChanged, false);

        Guardian::recordAccountEvent($this->createUser(), AccountEvent::PasswordChanged, mailTo: 'old@example.com');

        Notification::assertNothingSent();
    }

    public function test_an_account_event_that_is_not_a_security_event_sends_nothing(): void
    {
        Notification::fake();
        $user = $this->createUser();

        Guardian::recordAccountEvent($user, AccountEvent::LoginSucceeded);
        Guardian::recordAccountEvent($user, AccountEvent::LoginFailed);

        Notification::assertNothingSent();
    }

    public function test_an_event_only_to_be_kept_is_not_given_to_the_sender(): void
    {
        Notification::fake();
        $sent = false;
        NotificationsPlugin::get()->configure(sendUsing: function () use (&$sent) {
            $sent = true;
        });

        Guardian::recordAccountEvent($this->createUser(), AccountEvent::PasswordChanged, tellUser: false);

        $this->assertFalse($sent);
    }

    public function test_an_event_only_to_be_kept_sends_no_mail(): void
    {
        Notification::fake();

        Guardian::recordAccountEvent($this->createUser(), AccountEvent::PasswordChanged, mailTo: 'old@example.com', tellUser: false);

        Notification::assertNothingSent();
    }

    public function test_send_using_replaces_the_email_for_every_user(): void
    {
        Notification::fake();
        $sent = [];
        NotificationsPlugin::get()->configure(
            sendUsing: function ($user, SecurityEventType $event, array $details, Fortress $fortress) use (&$sent) {
                $sent[] = [$user->getKey(), $event, $details['count'], $fortress->getId()];
            },
        );
        $fortress = Guardian::getCurrentOrDefaultFortress();
        $user = $this->createUser(['email' => '']);

        $fortress->recordAccountEvent($user, AccountEvent::LoginFailures, ['count' => 3]);

        Notification::assertNothingSent();
        $this->assertSame([[$user->getKey(), AccountEvent::LoginFailures, 3, $fortress->getId()]], $sent);
    }

    public function test_a_failing_sender_is_rescued(): void
    {
        NotificationsPlugin::get()->configure(sendUsing: fn () => throw new RuntimeException('The SMS gateway is down.'));

        Guardian::recordAccountEvent($this->createUser(), AccountEvent::PasswordChanged);

        $this->addToAssertionCount(1);
    }

    public function test_a_failing_mail_is_rescued(): void
    {
        config(['mail.default' => 'missing']);

        Guardian::recordAccountEvent($this->createUser(), AccountEvent::PasswordChanged);

        $this->addToAssertionCount(1);
    }

    public function test_the_mail_says_when_where_and_from_which_device(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-10-06 14:30:00');
        $this->app['request']->server->set('REMOTE_ADDR', '203.0.113.7');
        $this->app['request']->headers->set('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36');
        $user = $this->createUser();

        Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);

        Notification::assertSentTo($user, SecurityAlertNotification::class, function (SecurityAlertNotification $notification) use ($user) {
            $lines = $notification->toMail($user)->introLines;

            return $notification->details === ['time' => now()->toIso8601String(), 'ip' => '203.0.113.7', 'device' => 'Chrome on Windows']
                && in_array('IP address: 203.0.113.7', $lines, true)
                && in_array('Device: Chrome on Windows', $lines, true)
                && in_array('When: October 6, 2026 2:30 PM UTC', $lines, true);
        });
    }

    public function test_the_mail_is_in_the_locale_of_the_request(): void
    {
        app()->setLocale('pt_BR');

        $this->assertSame('pt_BR', (new SecurityAlertNotification(AccountEvent::PasswordChanged))->locale);
    }

    public function test_the_mail_is_queued_on_the_configured_queue(): void
    {
        config(['guardian.queues.mail.connection' => 'redis', 'guardian.queues.mail.queue' => 'alerts']);

        $notification = new SecurityAlertNotification(AccountEvent::PasswordChanged);

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertSame('redis', $notification->connection);
        $this->assertSame('alerts', $notification->queue);
    }

    public function test_every_security_event_has_a_mail(): void
    {
        $events = array_filter(app(EventTypes::class)->accountEvents(), fn ($event) => $event instanceof SecurityEventType && $event->isSecurityEvent());

        $this->assertNotEmpty($events);

        foreach ($events as $event) {
            $mail = (new SecurityAlertNotification($event, ['count' => 2]))->toMail($this->createUser());

            $this->assertSame($event->label(), $mail->subject, $event->value);
            $this->assertSame($event->lines(['count' => 2]), array_slice($mail->introLines, 0, count($event->lines(['count' => 2]))), $event->value);
            $this->assertNull($mail->actionUrl);
        }
    }

    public function test_the_mail_offers_to_reset_the_password(): void
    {
        $mail = (new SecurityAlertNotification(AccountEvent::PasswordChanged, [], 'https://example.com/forgot'))->toMail($this->createUser());

        $this->assertContains(__("If you didn't do this, reset your password right away and contact us."), [...$mail->introLines, ...$mail->outroLines]);
        $this->assertSame(__('Reset password'), $mail->actionText);
        $this->assertSame('https://example.com/forgot', $mail->actionUrl);
    }

    public function test_the_action_of_the_event_takes_the_place_of_resetting_the_password(): void
    {
        $mail = (new SecurityAlertNotification(AccountEvent::PasswordChanged, [], 'https://example.com/forgot', ['label' => 'See your plan', 'url' => 'https://example.com/plan']))->toMail($this->createUser());

        $this->assertSame('See your plan', $mail->actionText);
        $this->assertSame('https://example.com/plan', $mail->actionUrl);
    }

    public function test_what_the_application_did_does_not_ask_the_user_to_reset_the_password(): void
    {
        $mail = (new SecurityAlertNotification(AccountEvent::SignedOutEverywhere, [], 'https://example.com/forgot'))->toMail($this->createUser());

        $this->assertNotContains(__("If you didn't do this, reset your password right away and contact us."), [...$mail->introLines, ...$mail->outroLines]);
        $this->assertNull($mail->actionUrl);
    }

    public function test_a_security_event_not_undone_by_resetting_the_password_asks_to_contact_us_instead(): void
    {
        $mail = (new SecurityAlertNotification(RecoveryAddressAccountEvent::RecoveryAddressChanged, [], 'https://example.com/forgot'))->toMail($this->createUser());

        $this->assertContains(__("If you didn't do this, contact us right away."), [...$mail->introLines, ...$mail->outroLines]);
        $this->assertNull($mail->actionUrl);
    }
}
