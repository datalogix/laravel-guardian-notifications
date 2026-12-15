<?php

namespace Datalogix\GuardianNotifications\Tests\Feature;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\Enums\PlanAccountEvent;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(NotificationsPlugin::make())]);
});

test('a security event of a plugin sends its mail', function () {
    Notification::fake();
    Guardian::registerAccountEvents(PlanAccountEvent::class);
    $user = $this->createUser();

    Guardian::getDefaultFortress()->recordAccountEvent($user, PlanAccountEvent::PlanChanged, ['plan' => 'pro']);

    Notification::assertSentTo($user, SecurityAlertNotification::class, function (SecurityAlertNotification $notification) use ($user): bool {
        $mail = $notification->toMail($user);

        return $mail->subject === 'Your plan was changed'
            && in_array('Your plan is now pro.', $mail->introLines, true)
            && $mail->actionUrl === 'https://example.com/plan';
    });
});

test('a security event of a plugin is turned on and off by value', function () {
    Guardian::registerAccountEvents(PlanAccountEvent::class);
    $plugin = NotificationsPlugin::get();

    expect($plugin->sends(PlanAccountEvent::PlanChanged))->toBeTrue();
    expect($plugin->sends(PlanAccountEvent::InvoiceIssued))->toBeFalse();

    $plugin->configure(also: [PlanAccountEvent::InvoiceIssued], except: ['plan_changed']);

    expect($plugin->sends(PlanAccountEvent::PlanChanged))->toBeFalse();
    expect($plugin->sends(PlanAccountEvent::InvoiceIssued))->toBeTrue();
});

test('an account event of a plugin that is not a security event is never sent', function () {
    Notification::fake();
    Guardian::registerAccountEvents(PlanAccountEvent::class);
    NotificationsPlugin::get()->configure(also: [PlanAccountEvent::PaymentFailed]);

    Guardian::getDefaultFortress()->recordAccountEvent($this->createUser(), PlanAccountEvent::PaymentFailed);

    expect(NotificationsPlugin::get()->sends(PlanAccountEvent::PaymentFailed))->toBeFalse();
    Notification::assertNothingSent();
});

test('an empty only turns off those of the plugins too', function () {
    Guardian::registerAccountEvents(PlanAccountEvent::class);
    $plugin = NotificationsPlugin::get()->configure(only: []);

    expect($plugin->sends(PlanAccountEvent::PlanChanged))->toBeFalse();
    expect($plugin->sends(AccountEvent::PasswordChanged))->toBeFalse();
});
