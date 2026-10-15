<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Support;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\RequestOrigin;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\TestCase;
use Illuminate\Support\Facades\Notification;

class RequestOriginTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(NotificationsPlugin::make())];
    }

    public function test_the_mail_sent_from_the_console_has_no_ip_address_or_device(): void
    {
        Notification::fake();
        RequestOrigin::markAsConsole($this->app['request']);
        $user = $this->createUser();

        Guardian::recordAccountEvent($user, AccountEvent::PasswordChanged);

        Notification::assertSentTo($user, SecurityAlertNotification::class, function (SecurityAlertNotification $notification) use ($user) {
            $lines = implode("\n", $notification->toMail($user)->introLines);

            return ! isset($notification->details['ip']) && ! isset($notification->details['device'])
                && ! str_contains($lines, 'IP address:') && ! str_contains($lines, 'Device:');
        });
    }
}
