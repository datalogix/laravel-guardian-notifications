<?php

namespace Datalogix\GuardianNotifications\Tests\Feature;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\Concerns\MakesAlertOnlyFortresses;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MakesAlertOnlyFortresses::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => $this->onlyAlerts(NotificationsPlugin::make(sendUsing: fn () => null)));
});

test('a sender in place of the mail sends no emails', function () {
    expect(Guardian::getDefaultFortress()->sendsEmails())->toBeFalse();
});

test('a sender still notifies the users of the events sent', function () {
    expect(Guardian::getDefaultFortress()->notifiesUsersOf(AccountEvent::PasswordChanged))->toBeTrue();
});
