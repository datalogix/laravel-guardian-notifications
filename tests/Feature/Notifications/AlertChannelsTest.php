<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Notifications;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(NotificationsPlugin::make(channels: ['mail', 'database']))]);
});

beforeEach(function () {
    Notification::fake();
});

test('an alert goes by e-mail and to the database', function () {
    $user = $this->createUser();

    Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);

    Notification::assertSentTo($user, SecurityAlertNotification::class, fn (SecurityAlertNotification $notification, array $channels) => $channels === ['mail', 'database']);
});

test('a user without an e-mail still gets it in the database', function () {
    $user = $this->createUser(['email' => '']);

    Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);

    Notification::assertSentTo($user, SecurityAlertNotification::class, fn (SecurityAlertNotification $notification, array $channels) => $channels === ['database']);
});

test('an address given gets the e-mail and the user the rest', function () {
    $user = $this->createUser();

    Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged, mailTo: 'old@example.com');

    Notification::assertSentTo(new AnonymousNotifiable, SecurityAlertNotification::class, fn (SecurityAlertNotification $notification, array $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'old@example.com' && $channels === ['mail']);
    Notification::assertSentTo($user, SecurityAlertNotification::class, fn (SecurityAlertNotification $notification, array $channels) => $channels === ['database']);
});

test('the database keeps what the application shows', function () {
    $data = (new SecurityAlertNotification(AccountEvent::PasswordChanged, ['ip' => '203.0.113.7'], channels: ['database']))->toArray($this->createUser());

    expect($data['event'])->toBe('password_changed');
    expect($data['title'])->toBe(AccountEvent::PasswordChanged->label());
    expect($data['details'])->toBe(['ip' => '203.0.113.7']);
});

test('by default only the e-mail', function () {
    expect(NotificationsPlugin::make()->getChannels())->toBe(['mail']);
});
