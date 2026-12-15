<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlow;
use Datalogix\GuardianDevices\DevicesPlugin;
use Datalogix\GuardianNotifications\Exceptions\NotificationsConfigurationException;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpFoundation\Cookie;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(DevicesPlugin::make())->plugin(NotificationsPlugin::make())]);
});

test('the new device alert needs the devices plugin', function () {
    $fortress = Fortress::make()->id('app')->plugin($plugin = NotificationsPlugin::make(also: ['logged_in_from_new_device']));

    expect(fn () => $plugin->validate($fortress))->toThrow(NotificationsConfigurationException::class, NotificationsConfigurationException::newDevicesWithoutTracking('app')->getMessage());
});

test('the new device alert with the devices plugin is valid', function () {
    $fortress = Fortress::make()->id('app')->plugin(DevicesPlugin::make())->plugin($plugin = NotificationsPlugin::make(also: ['logged_in_from_new_device']));

    $plugin->validate($fortress);

    expect(DevicesPlugin::enabledFor($fortress))->toBeTrue();
});

test('turning the alert off does not need it', function () {
    $fortress = Fortress::make()->id('app')->plugin($plugin = NotificationsPlugin::make(also: ['logged_in_from_new_device']));

    $plugin->configure(except: ['logged_in_from_new_device']);
    $plugin->validate($fortress);

    expect(DevicesPlugin::enabledFor($fortress))->toBeFalse();
});

test('a login tracked without the alert does not alert', function () {
    Notification::fake();

    app(PostAuthenticationFlow::class)->handle(new LoginAttempt($this->createUser(), false, 'password'));

    expect(collect(app('cookie')->getQueuedCookies())->first(fn (Cookie $cookie) => str_ends_with($cookie->getName(), '_devices')))->not->toBeNull();
    Notification::assertNothingSent();
});
