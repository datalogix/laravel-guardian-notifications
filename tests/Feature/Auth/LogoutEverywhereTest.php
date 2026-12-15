<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Auth;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(NotificationsPlugin::make())]);
});

test('the alert is off unless asked for', function () {
    Notification::fake();

    Guardian::logoutEverywhere($this->createUser());

    Notification::assertNothingSent();
});

test('the alert tells the user when asked for with the notes given', function () {
    Notification::fake();
    NotificationsPlugin::get()->configure(also: [AccountEvent::LoggedOutEverywhere]);
    $user = $this->createUser();

    Guardian::logoutEverywhere($user, ['Your sessions were ended by the support team.']);

    Notification::assertSentToTimes($user, SecurityAlertNotification::class, 1);
    Notification::assertSentTo($user, SecurityAlertNotification::class, fn ($notification) => $notification->event === AccountEvent::LoggedOutEverywhere
        && $notification->details['notes'] === ['Your sessions were ended by the support team.']
        && in_array('Your sessions were ended by the support team.', $notification->toMail($user)->introLines, true));
});
