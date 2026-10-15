<?php

namespace Datalogix\GuardianNotifications\Tests\Feature;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Fixtures\Enums\PlanAccountEvent;
use Illuminate\Support\Facades\Notification;

class EventTypesTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(NotificationsPlugin::make())];
    }

    public function test_a_security_event_of_a_plugin_sends_its_mail(): void
    {
        Notification::fake();
        Guardian::registerAccountEvents(PlanAccountEvent::class);
        $user = $this->createUser();

        Guardian::getDefaultFortress()->recordAccountEvent($user, PlanAccountEvent::PlanChanged, ['plan' => 'pro']);

        Notification::assertSentTo($user, SecurityAlertNotification::class, function (SecurityAlertNotification $notification) use ($user) {
            $mail = $notification->toMail($user);

            return $mail->subject === 'Your plan was changed'
                && in_array('Your plan is now pro.', $mail->introLines, true)
                && $mail->actionUrl === 'https://example.com/plan';
        });
    }

    public function test_a_security_event_of_a_plugin_is_turned_on_and_off_by_value(): void
    {
        Guardian::registerAccountEvents(PlanAccountEvent::class);
        $plugin = NotificationsPlugin::make();

        $this->assertTrue($plugin->sends(PlanAccountEvent::PlanChanged));
        $this->assertFalse($plugin->sends(PlanAccountEvent::Invoice));

        $plugin->alert('plan_changed', false)->alert(PlanAccountEvent::Invoice);

        $this->assertFalse($plugin->sends(PlanAccountEvent::PlanChanged));
        $this->assertTrue($plugin->sends(PlanAccountEvent::Invoice));
    }

    public function test_an_account_event_of_a_plugin_that_is_not_a_security_event_is_never_sent(): void
    {
        Notification::fake();
        Guardian::registerAccountEvents(PlanAccountEvent::class);
        NotificationsPlugin::get()->alert(PlanAccountEvent::PaymentFailed);

        Guardian::getDefaultFortress()->recordAccountEvent($this->createUser(), PlanAccountEvent::PaymentFailed);

        $this->assertFalse(NotificationsPlugin::get()->sends(PlanAccountEvent::PaymentFailed));
        Notification::assertNothingSent();
    }

    public function test_without_alerts_turns_off_those_of_the_plugins_too(): void
    {
        Guardian::registerAccountEvents(PlanAccountEvent::class);
        $plugin = NotificationsPlugin::make()->withoutAlerts();

        $this->assertFalse($plugin->sends(PlanAccountEvent::PlanChanged));
        $this->assertFalse($plugin->sends(AccountEvent::PasswordChanged));
    }
}
