<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Support;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Requests\RequestOrigin;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(NotificationsPlugin::make())]);
});

test('the mail sent from the console has no ip address or device', function () {
    Notification::fake();
    RequestOrigin::markAsConsole($this->app['request']);
    $user = $this->createUser();

    Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);

    Notification::assertSentTo($user, SecurityAlertNotification::class, function (SecurityAlertNotification $notification) use ($user): bool {
        $lines = implode("\n", $notification->toMail($user)->introLines);

        return ! isset($notification->details['ip']) && ! isset($notification->details['device'])
            && ! str_contains($lines, 'IP address:') && ! str_contains($lines, 'Device:');
    });
});
