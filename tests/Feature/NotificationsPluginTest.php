<?php

namespace Datalogix\GuardianNotifications\Tests\Feature;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Exceptions\PasswordConfirmationConfigurationException;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\FortressRegistry;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianDevices\Enums\DeviceAccountEvent;
use Datalogix\GuardianNotifications\Exceptions\NotificationsConfigurationException;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use ValueError;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(NotificationsPlugin::make())]);
});

function added(NotificationsPlugin $plugin): NotificationsPlugin
{
    Fortress::make()->id('app')->plugin($plugin);

    return $plugin;
}

test('the security events are sent by default but the new device and the application ones', function () {
    $plugin = added(NotificationsPlugin::make());

    foreach (AccountEvent::cases() as $event) {
        expect($plugin->sends($event))->toBe($event->isNotifiedByDefault(), $event->value);
    }

    expect($plugin->sends(DeviceAccountEvent::LoggedInFromNewDevice))->toBeFalse();
    expect($plugin->sends(AccountEvent::LoggedOutEverywhere))->toBeFalse();
    expect($plugin->getSender())->toBeNull();
    expect($plugin->getId())->toBe('notifications');
});

test('also adds to the recommended events and except takes some out, by case or value', function () {
    $plugin = added(NotificationsPlugin::make(also: ['logged_in_from_new_device', AccountEvent::LoggedOutEverywhere], except: [AccountEvent::PasswordChanged]));

    expect($plugin->sends(DeviceAccountEvent::LoggedInFromNewDevice))->toBeTrue();
    expect($plugin->sends(AccountEvent::LoggedOutEverywhere))->toBeTrue();
    expect($plugin->sends(AccountEvent::PasswordChanged))->toBeFalse();
    expect($plugin->sends(AccountEvent::PasswordReset))->toBeTrue();
});

test('only takes the place of the recommended events', function () {
    $plugin = added(NotificationsPlugin::make(only: [AccountEvent::LoginPaused]));

    expect($plugin->sends(AccountEvent::LoginPaused))->toBeTrue();
    expect($plugin->sends(AccountEvent::PasswordChanged))->toBeFalse();

    $plugin->configure(only: []);

    expect($plugin->sendsAny())->toBeFalse();
});

test('calling configure again keeps what it did not pass', function () {
    $sender = fn () => null;
    $plugin = added(NotificationsPlugin::make(only: [], sendUsing: $sender, alertPreferencesRouteSlug: 'my/alerts'));
    $plugin->configure(also: [AccountEvent::PasswordChanged])->configure(alertPreferencesRouteName: 'alerts');

    expect($plugin->sends(AccountEvent::PasswordChanged))->toBeTrue();
    expect($plugin->sends(AccountEvent::PasswordReset))->toBeFalse();
    expect($plugin->getSender())->toBe($sender);
    expect($plugin->getAlertPreferencesFeature()->getRouteSlug())->toBe('/my/alerts');
});

test('an account event that is not a security event is never sent', function () {
    $plugin = added(NotificationsPlugin::make(only: [AccountEvent::LoggedIn, 'logged_out']));

    expect($plugin->sends(AccountEvent::LoggedIn))->toBeFalse();
    expect($plugin->sends(AccountEvent::LoggedOut))->toBeFalse();
});

test('an unknown account event fails', function () {
    expect(fn () => added(NotificationsPlugin::make(except: ['plan_changed'])))->toThrow(ValueError::class);
});

test('a fortress without the plugin sends nothing', function () {
    expect(NotificationsPlugin::sendsFor(Fortress::make()->id('app'), AccountEvent::PasswordChanged))->toBeFalse();
});

test('a fortress with the plugin sends what it turns on', function () {
    $fortress = Guardian::getCurrentOrDefaultFortress();

    expect(NotificationsPlugin::sendsFor($fortress, AccountEvent::PasswordChanged))->toBeTrue();
    expect(NotificationsPlugin::sendsFor($fortress, DeviceAccountEvent::LoggedInFromNewDevice))->toBeFalse();
    expect(NotificationsPlugin::for($fortress))->toBe(NotificationsPlugin::get());
    expect(NotificationsPlugin::get()->getFortress())->toBe($fortress);
});

test('the fortress tells others which events it notifies its users of', function () {
    $fortress = Guardian::getCurrentOrDefaultFortress();

    expect($fortress->notifiesUsersOf(AccountEvent::PasswordChanged))->toBeTrue();
    expect($fortress->notifiesUsersOf('password_reset'))->toBeTrue();
    expect($fortress->notifiesUsersOf(DeviceAccountEvent::LoggedInFromNewDevice))->toBeFalse();
    expect($fortress->notifiesUsersOf(AccountEvent::LoggedIn))->toBeFalse();
});

test('the events left out are not notified, nor any when the plugin sends none', function () {
    $plugin = added(NotificationsPlugin::make(except: [AccountEvent::PasswordChanged]));
    $fortress = $plugin->getFortress();

    expect($fortress->notifiesUsersOf(AccountEvent::PasswordChanged))->toBeFalse();
    expect($fortress->notifiesUsersOf(AccountEvent::PasswordReset))->toBeTrue();

    $plugin->configure(only: []);

    expect($fortress->notifiesUsersOf(AccountEvent::PasswordReset))->toBeFalse();
    expect(Fortress::make()->id('other')->notifiesUsersOf(AccountEvent::PasswordReset))->toBeFalse();
});

test('an unknown channel is refused', function () {
    $registry = new FortressRegistry;
    $registry->register(Fortress::make()->id('default')->default()->basic()->plugin(NotificationsPlugin::make(channels: ['mail', 'sms'])));

    expect(fn () => $registry->validate())->toThrow(NotificationsConfigurationException::class);
});

test('the preferences need the password confirmation of the fortress', function () {
    $registry = new FortressRegistry;
    $registry->register(Fortress::make()->id('default')->default()->login()->plugin(NotificationsPlugin::make(alertPreferences: true)));

    expect(fn () => $registry->validate())->toThrow(
        PasswordConfirmationConfigurationException::class,
        PasswordConfirmationConfigurationException::missing('default', 'alertPreferences')->getMessage(),
    );
});

test('without the preferences the password confirmation is not needed', function () {
    $registry = new FortressRegistry;
    $registry->register(Fortress::make()->id('default')->default()->login()->plugin(NotificationsPlugin::make()));

    expect(fn () => $registry->validate())->not->toThrow(PasswordConfirmationConfigurationException::class);
});
