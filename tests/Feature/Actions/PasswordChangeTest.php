<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Actions;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\Actions\ChangePassword;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(NotificationsPlugin::make())]);
});

it('alerts the user', function () {
    Notification::fake();
    $user = $this->createUser(['password' => Hash::make('current-password-123')]);
    $this->actingAs($user);

    app(ChangePassword::class)($user, 'new-password-123');

    Notification::assertSentTo($user, SecurityAlertNotification::class, fn ($notification) => $notification->event === AccountEvent::PasswordChanged);
});
