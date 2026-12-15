<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Notifications;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\Concerns\LogsInWithPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpFoundation\Cookie;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(LogsInWithPassword::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(NotificationsPlugin::make())]);
});

beforeEach(function () {
    Notification::fake();
});

it('is off by default', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    $this->logIn($user);

    Notification::assertNothingSent();
    expect(collect(app('cookie')->getQueuedCookies())->filter(fn (Cookie $cookie) => str_ends_with($cookie->getName(), '_devices')))->toBeEmpty();
});
