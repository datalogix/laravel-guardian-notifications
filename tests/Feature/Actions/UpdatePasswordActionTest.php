<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Actions;

use Datalogix\Guardian\Actions\UpdatePassword;
use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Fortress;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\TestCase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

class UpdatePasswordActionTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->passwordUpdate()->plugin(NotificationsPlugin::make())];
    }

    public function test_it_alerts_the_user(): void
    {
        Notification::fake();
        $user = $this->createUser(['password' => Hash::make('current-password-123')]);
        $this->actingAs($user);

        app(UpdatePassword::class)([
            'current_password' => 'current-password-123',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ]);

        Notification::assertSentTo($user, SecurityAlertNotification::class, fn ($notification) => $notification->event === AccountEvent::PasswordChanged);
    }
}
