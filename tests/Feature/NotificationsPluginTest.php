<?php

namespace Datalogix\GuardianNotifications\Tests\Feature;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\TestCase;
use Datalogix\GuardianPluginKit\Enums\DeviceAccountEvent;
use Datalogix\GuardianPluginKit\Support\KnownDevices;
use ValueError;

class NotificationsPluginTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(NotificationsPlugin::make())];
    }

    public function test_the_security_events_are_sent_by_default_but_the_new_device_and_the_application_ones(): void
    {
        $plugin = NotificationsPlugin::make();

        foreach (AccountEvent::cases() as $event) {
            $this->assertSame($event->isSentByDefault(), $plugin->sends($event), $event->value);
        }

        $this->assertFalse($plugin->sends(DeviceAccountEvent::NewDevice));
        $this->assertFalse($plugin->sends(AccountEvent::SignedOutEverywhere));
        $this->assertNull($plugin->getSender());
        $this->assertSame('notifications', $plugin->getId());
    }

    public function test_make_takes_what_configure_takes(): void
    {
        $sender = fn () => null;
        $plugin = NotificationsPlugin::make(passwordChanged: false, newDevice: true, sendUsing: $sender);

        $this->assertFalse($plugin->sends(AccountEvent::PasswordChanged));
        $this->assertTrue($plugin->sends(DeviceAccountEvent::NewDevice));
        $this->assertTrue($plugin->sends(AccountEvent::PasswordReset));
        $this->assertSame($sender, $plugin->getSender());
    }

    public function test_calling_configure_again_keeps_what_it_did_not_pass(): void
    {
        $sender = fn () => null;
        $plugin = NotificationsPlugin::make()->withoutAlerts()->configure(newDevice: true, sendUsing: $sender);

        $this->assertTrue($plugin->sends(DeviceAccountEvent::NewDevice));
        $this->assertFalse($plugin->sends(AccountEvent::PasswordChanged));

        $plugin->configure(passwordChanged: true)->configure(newDevice: false);

        $this->assertTrue($plugin->sends(AccountEvent::PasswordChanged));
        $this->assertFalse($plugin->sends(DeviceAccountEvent::NewDevice));
        $this->assertSame($sender, $plugin->getSender());
    }

    public function test_a_security_event_is_turned_on_and_off_by_case_or_value(): void
    {
        $plugin = NotificationsPlugin::make()
            ->alert(AccountEvent::PasswordChanged, false)
            ->alert('signed_out_everywhere');

        $this->assertFalse($plugin->sends(AccountEvent::PasswordChanged));
        $this->assertTrue($plugin->sends(AccountEvent::SignedOutEverywhere));
    }

    public function test_an_account_event_that_is_not_a_security_event_is_never_sent(): void
    {
        $plugin = NotificationsPlugin::make()->alert(AccountEvent::LoginSucceeded)->alert('logout');

        $this->assertFalse($plugin->sends(AccountEvent::LoginSucceeded));
        $this->assertFalse($plugin->sends(AccountEvent::Logout));
        $this->assertFalse($plugin->sends(AccountEvent::LoginFailed));
    }

    public function test_an_unknown_account_event_fails(): void
    {
        $this->expectException(ValueError::class);

        NotificationsPlugin::make()->alert('plan_changed');
    }

    public function test_without_alerts_turns_every_security_event_off_until_turned_on_again(): void
    {
        $plugin = NotificationsPlugin::make(passwordReset: true)->withoutAlerts();

        foreach (AccountEvent::cases() as $event) {
            $this->assertFalse($plugin->sends($event), $event->value);
        }

        $plugin->alert(AccountEvent::LoginFailures);

        $this->assertTrue($plugin->sends(AccountEvent::LoginFailures));
    }

    public function test_a_fortress_without_the_plugin_sends_nothing(): void
    {
        $this->assertFalse(NotificationsPlugin::sendsFor(Fortress::make()->id('app'), AccountEvent::PasswordChanged));
    }

    public function test_a_fortress_with_the_plugin_sends_what_it_turns_on(): void
    {
        $fortress = Guardian::getCurrentOrDefaultFortress();

        $this->assertTrue(NotificationsPlugin::sendsFor($fortress, AccountEvent::PasswordChanged));
        $this->assertFalse(NotificationsPlugin::sendsFor($fortress, DeviceAccountEvent::NewDevice));
        $this->assertSame(NotificationsPlugin::get(), NotificationsPlugin::for($fortress));
        $this->assertSame($fortress, NotificationsPlugin::get()->getFortress());
    }

    public function test_the_devices_are_tracked_while_the_new_device_alert_is_sent(): void
    {
        $fortress = Fortress::make()->id('app')->plugin($plugin = NotificationsPlugin::make());

        $this->assertFalse(KnownDevices::tracks($fortress));

        $plugin->alert(DeviceAccountEvent::NewDevice);

        $this->assertTrue(KnownDevices::tracks($fortress));

        $plugin->withoutAlerts();

        $this->assertFalse(KnownDevices::tracks($fortress));
    }

    public function test_the_mail_is_translated_to_portuguese(): void
    {
        app()->setLocale('pt_BR');

        $mail = (new SecurityAlertNotification(AccountEvent::PasswordChanged, [
            'ip' => '203.0.113.7',
            'device' => 'Chrome on Windows',
        ], 'https://example.com/forgot'))->toMail($this->createUser());

        $this->assertSame('Olá!', $mail->greeting);
        $this->assertContains('Endereço IP: 203.0.113.7', $mail->introLines);
        $this->assertContains('Dispositivo: Chrome on Windows', $mail->introLines);
        $this->assertContains('Se não foi você, redefina sua senha agora mesmo e entre em contato conosco.', [...$mail->introLines, ...$mail->outroLines]);
        $this->assertSame('Redefinir senha', $mail->actionText);
    }
}
