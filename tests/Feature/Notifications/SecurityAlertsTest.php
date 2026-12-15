<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Notifications;

use Datalogix\Guardian\Actions\ResetPassword;
use Datalogix\Guardian\Contracts\AccountEventType;
use Datalogix\Guardian\Contracts\SecurityEventType;
use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Registries\EventTypes;
use Datalogix\Guardian\Testing\Fixtures\Enums\RecoveryAddressAccountEvent;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\Fixtures\CustomSecurityAlertNotification;
use Datalogix\GuardianNotifications\Tests\Fixtures\LocalePreferringUser;
use Datalogix\GuardianNotifications\Tests\Fixtures\UndoableEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use RuntimeException;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(NotificationsPlugin::make())]);
});

function assertAlerted(User $user, SecurityEventType $event, int $times = 1): void
{
    Notification::assertSentToTimes($user, SecurityAlertNotification::class, $times);
    Notification::assertSentTo($user, SecurityAlertNotification::class, fn (SecurityAlertNotification $notification) => $notification->event === $event);
}

test('resetting the password alerts the user', function () {
    Notification::fake();
    $user = $this->createUser();

    app(ResetPassword::class)([
        'token' => Password::broker()->createToken($user),
        'identifier' => $user->email,
        'password' => 'NewPassword123!',
        'password_confirmation' => 'NewPassword123!',
    ]);

    assertAlerted($user, AccountEvent::PasswordReset);
});

test('users without an email are skipped', function () {
    Notification::fake();
    $user = $this->createUser(['email' => '']);

    Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);

    Notification::assertNothingSent();
});

test('the address given gets the mail in place of the user', function () {
    Notification::fake();
    $user = $this->createUser(['email' => '']);

    Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged, mailTo: 'old@example.com');

    Notification::assertNotSentTo($user, SecurityAlertNotification::class);
    Notification::assertSentOnDemand(SecurityAlertNotification::class, fn (SecurityAlertNotification $notification, array $channels, object $notifiable) => $notifiable->routes['mail'] === 'old@example.com'
        && $notification->event === AccountEvent::PasswordChanged);
});

test('an application can bind its own notification', function () {
    Notification::fake();
    $this->app->bind(SecurityAlertNotification::class, CustomSecurityAlertNotification::class);
    $user = $this->createUser();

    Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);

    Notification::assertSentTo($user, CustomSecurityAlertNotification::class, fn (CustomSecurityAlertNotification $notification) => $notification->event === AccountEvent::PasswordChanged
        && $notification->forgotPasswordUrl === Guardian::getForgotPasswordFeature()->getUrl()
        && filled($notification->details['time'] ?? null)
        && $notification->toMail($user)->subject === '[Acme] '.__('Your password was changed'));
});

test('a bound notification still skips users without an email', function () {
    Notification::fake();
    $this->app->bind(SecurityAlertNotification::class, CustomSecurityAlertNotification::class);

    Guardian::recordAccountEvent($this->createUser(['email' => '']), AccountEvent::PasswordChanged);

    Notification::assertNothingSent();
});

test('a turned off security event sends nothing', function () {
    Notification::fake();
    NotificationsPlugin::get()->configure(except: [AccountEvent::PasswordChanged]);

    Guardian::recordAccountEvent($this->createUser(), AccountEvent::PasswordChanged, mailTo: 'old@example.com');

    Notification::assertNothingSent();
});

test('an account event that is not a security event sends nothing', function () {
    Notification::fake();
    $user = $this->createUser();

    Guardian::recordAccountEvent($user, AccountEvent::LoggedIn);
    Guardian::recordAccountEvent($user, AccountEvent::LoginFailed);

    Notification::assertNothingSent();
});

test('an event only to be kept is not given to the sender', function () {
    Notification::fake();
    $sent = false;
    NotificationsPlugin::get()->configure(sendUsing: function () use (&$sent) {
        $sent = true;
    });

    Guardian::recordAccountEvent($this->createUser(), AccountEvent::PasswordChanged, notifyUser: false);

    expect($sent)->toBeFalse();
});

test('an event only to be kept sends no mail', function () {
    Notification::fake();

    Guardian::recordAccountEvent($this->createUser(), AccountEvent::PasswordChanged, mailTo: 'old@example.com', notifyUser: false);

    Notification::assertNothingSent();
});

test('sendUsing replaces the email for every user', function () {
    Notification::fake();
    $sent = [];
    NotificationsPlugin::get()->configure(
        sendUsing: function (AccountEventRecorded $recorded, array $details) use (&$sent) {
            $sent[] = [$recorded->user->getKey(), $recorded->type, $details['count'], $recorded->fortress->getId(), $recorded->mailTo];
        },
    );
    $fortress = Guardian::getCurrentOrDefaultFortress();
    $user = $this->createUser(['email' => '']);

    $fortress->recordAccountEvent($user, AccountEvent::LoginPaused, ['count' => 3], mailTo: 'old@example.com');

    Notification::assertNothingSent();
    expect($sent)->toBe([[$user->getKey(), AccountEvent::LoginPaused, 3, $fortress->getId(), 'old@example.com']]);
});

test('a failing sender is rescued', function () {
    NotificationsPlugin::get()->configure(sendUsing: fn () => throw new RuntimeException('The SMS gateway is down.'));

    Guardian::recordAccountEvent($this->createUser(), AccountEvent::PasswordChanged);

    $this->addToAssertionCount(1);
});

test('a failing mail is rescued', function () {
    config(['mail.default' => 'missing']);

    Guardian::recordAccountEvent($this->createUser(), AccountEvent::PasswordChanged);

    $this->addToAssertionCount(1);
});

test('the mail says when, where and from which device', function () {
    Notification::fake();
    Date::setTestNow('2026-10-06 14:30:00');
    $this->app['request']->server->set('REMOTE_ADDR', '203.0.113.7');
    $this->app['request']->headers->set('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36');
    $user = $this->createUser();

    Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);

    Notification::assertSentTo($user, SecurityAlertNotification::class, function (SecurityAlertNotification $notification) use ($user): bool {
        $lines = $notification->toMail($user)->introLines;

        return $notification->details === ['time' => now()->toIso8601String(), 'ip' => '203.0.113.7', 'device' => 'Chrome on Windows']
            && in_array('IP address: 203.0.113.7', $lines, true)
            && in_array('Device: Chrome on Windows', $lines, true)
            && in_array('When: October 6, 2026 2:30 PM UTC', $lines, true);
    });
});

test('the mail is in the locale of the request', function () {
    Notification::fake();
    app()->setLocale('pt_BR');
    $user = $this->createUser();

    Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);

    Notification::assertSentTo($user, SecurityAlertNotification::class, fn (SecurityAlertNotification $notification) => $notification->locale === 'pt_BR');
});

test('the mail is in the locale the user prefers', function () {
    Notification::fake();
    app()->setLocale('pt_BR');
    $user = LocalePreferringUser::query()->findOrFail($this->createUser()->getKey());

    Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged, mailTo: 'old@example.com');

    Notification::assertSentOnDemand(SecurityAlertNotification::class, fn (SecurityAlertNotification $notification) => $notification->locale === 'es');
});

test('the mail waits for the transaction to commit', function () {
    expect((new SecurityAlertNotification(AccountEvent::PasswordChanged))->afterCommit)->toBeTrue();
});

test('a user gets three alerts of a type an hour', function () {
    Notification::fake();
    $user = $this->createUser();

    foreach (range(1, 4) as $ignored) {
        Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);
    }

    Guardian::recordAccountEvent($user, AccountEvent::PasswordReset);

    Notification::assertSentToTimes($user, SecurityAlertNotification::class, 4);
    Notification::assertSentTo($user, SecurityAlertNotification::class, fn (SecurityAlertNotification $notification) => $notification->event === AccountEvent::PasswordReset);

    $this->travel(61)->minutes();
    Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);

    Notification::assertSentToTimes($user, SecurityAlertNotification::class, 5);
});

test('the throttle counts each user apart', function () {
    Notification::fake();
    NotificationsPlugin::get()->configure(throttle: 1);
    [$first, $second] = [$this->createUser(), $this->createUser()];

    Guardian::recordAccountEvent($first, AccountEvent::PasswordChanged);
    Guardian::recordAccountEvent($first, AccountEvent::PasswordChanged);
    Guardian::recordAccountEvent($second, AccountEvent::PasswordChanged);

    assertAlerted($first, AccountEvent::PasswordChanged);
    assertAlerted($second, AccountEvent::PasswordChanged);
});

test('without a throttle every alert is sent', function () {
    Notification::fake();
    NotificationsPlugin::get()->configure(throttle: false);
    $user = $this->createUser();

    foreach (range(1, 5) as $ignored) {
        Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);
    }

    assertAlerted($user, AccountEvent::PasswordChanged, 5);
});

test('the throttle also holds the sender', function () {
    $sent = 0;
    NotificationsPlugin::get()->configure(sendUsing: function () use (&$sent) {
        $sent++;
    },
        throttle: 2);
    $user = $this->createUser();

    foreach (range(1, 3) as $ignored) {
        Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);
    }

    expect($sent)->toBe(2);
});

test('the mail is queued on the configured queue', function () {
    config(['guardian.queues.mail.connection' => 'redis', 'guardian.queues.mail.queue' => 'alerts']);

    $notification = new SecurityAlertNotification(AccountEvent::PasswordChanged);

    expect($notification)->toBeInstanceOf(ShouldQueue::class);
    expect($notification->connection)->toBe('redis');
    expect($notification->queue)->toBe('alerts');
});

test('every security event has a mail', function () {
    $events = array_filter(app(EventTypes::class)->accountEvents(), fn (AccountEventType $event) => $event instanceof SecurityEventType && $event->isSecurityEvent());

    expect($events)->not->toBeEmpty();

    foreach ($events as $event) {
        $mail = (new SecurityAlertNotification($event, ['count' => 2]))->toMail($this->createUser());

        expect($mail->subject)->toBe($event->label(), $event->value);
        expect(array_slice($mail->introLines, 0, count($event->lines(['count' => 2]))))->toBe($event->lines(['count' => 2]), $event->value);
        expect($mail->actionUrl)->toBeNull();
    }
});

test('the mail offers to reset the password', function () {
    $mail = (new SecurityAlertNotification(AccountEvent::PasswordChanged, [], 'https://example.com/forgot'))->toMail($this->createUser());

    expect([...$mail->introLines, ...$mail->outroLines])->toContain(__("If you didn't do this, reset your password right away and contact us."));
    expect($mail->actionText)->toBe(__('Reset password'));
    expect($mail->actionUrl)->toBe('https://example.com/forgot');
});

test('the action of the event takes the place of resetting the password', function () {
    $mail = (new SecurityAlertNotification(AccountEvent::PasswordChanged, [], 'https://example.com/forgot', ['label' => 'See your plan', 'url' => 'https://example.com/plan']))->toMail($this->createUser());

    expect($mail->actionText)->toBe('See your plan');
    expect($mail->actionUrl)->toBe('https://example.com/plan');
});

test('what the application did does not ask the user to reset the password', function () {
    $mail = (new SecurityAlertNotification(AccountEvent::LoggedOutEverywhere, [], 'https://example.com/forgot'))->toMail($this->createUser());

    expect([...$mail->introLines, ...$mail->outroLines])->not->toContain(__("If you didn't do this, reset your password right away and contact us."));
    expect($mail->actionUrl)->toBeNull();
});

test('a security event not undone by resetting the password asks to contact us instead', function () {
    $mail = (new SecurityAlertNotification(RecoveryAddressAccountEvent::RecoveryAddressChanged, [], 'https://example.com/forgot'))->toMail($this->createUser());

    expect([...$mail->introLines, ...$mail->outroLines])->toContain(__("If you didn't do this, contact us right away."));
    expect($mail->actionUrl)->toBeNull();
});

test('an event a reset does not undo still brings its own action', function () {
    $mail = (new SecurityAlertNotification(UndoableEvent::Changed, [], 'https://example.com/forgot', ['label' => 'Undo this change', 'url' => 'https://example.com/undo']))->toMail($this->createUser());

    expect($mail->actionText)->toBe('Undo this change');
    expect($mail->actionUrl)->toBe('https://example.com/undo');
});

test('the mail is translated to Portuguese', function () {
    app()->setLocale('pt_BR');

    $mail = (new SecurityAlertNotification(AccountEvent::PasswordChanged, [
        'ip' => '203.0.113.7',
        'device' => 'Chrome on Windows',
    ], 'https://example.com/forgot'))->toMail($this->createUser());

    expect($mail->greeting)->toBe('Olá!');
    expect($mail->introLines)->toContain('Endereço IP: 203.0.113.7');
    expect($mail->introLines)->toContain('Dispositivo: Chrome on Windows');
    expect([...$mail->introLines, ...$mail->outroLines])->toContain('Se não foi você, redefina sua senha agora mesmo e entre em contato conosco.');
    expect($mail->actionText)->toBe('Redefinir senha');
});
