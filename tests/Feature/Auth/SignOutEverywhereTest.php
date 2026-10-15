<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Auth;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\TestCase;
use Illuminate\Support\Facades\Notification;

class SignOutEverywhereTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(NotificationsPlugin::make())];
    }

    public function test_the_alert_is_off_unless_asked_for(): void
    {
        Notification::fake();

        Guardian::signOutEverywhere($this->createUser());

        Notification::assertNothingSent();
    }

    public function test_the_alert_tells_the_user_when_asked_for_with_the_notes_given(): void
    {
        Notification::fake();
        NotificationsPlugin::get()->configure(signedOutEverywhere: true);
        $user = $this->createUser();

        Guardian::signOutEverywhere($user, ['Your sessions were ended by the support team.']);

        Notification::assertSentToTimes($user, SecurityAlertNotification::class, 1);
        Notification::assertSentTo($user, SecurityAlertNotification::class, fn ($notification) => $notification->event === AccountEvent::SignedOutEverywhere
            && $notification->details['notes'] === ['Your sessions were ended by the support team.']
            && in_array('Your sessions were ended by the support team.', $notification->toMail($user)->introLines, true));
    }
}
