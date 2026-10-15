<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\PostAuthenticationFlow;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\TestCase;
use Datalogix\GuardianPluginKit\Support\KnownDevices;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpFoundation\Cookie;

class KnownDevicesTest extends TestCase
{
    protected function fortresses(): array
    {
        $fortress = Fortress::make()->basic()->plugin(NotificationsPlugin::make());

        KnownDevices::trackWhen($fortress, 'plans', fn () => true);

        return [$fortress];
    }

    public function test_the_new_device_alert_tracks_them(): void
    {
        $this->assertTrue(KnownDevices::tracks(Fortress::make()->id('app')->plugin(NotificationsPlugin::make(newDevice: true))));
        $this->assertFalse(KnownDevices::tracks(Fortress::make()->id('app')->plugin(NotificationsPlugin::make())));
    }

    public function test_turning_the_alert_off_stops_tracking_them(): void
    {
        $fortress = Fortress::make()->id('app')->plugin($plugin = NotificationsPlugin::make(newDevice: true));

        $plugin->alert('new_device', false);

        $this->assertFalse(KnownDevices::tracks($fortress));
    }

    public function test_a_condition_given_again_under_the_same_name_takes_the_place_of_the_first(): void
    {
        $fortress = Fortress::make()->id('app')->plugin(NotificationsPlugin::make(newDevice: true));

        KnownDevices::trackWhen($fortress, 'new-device-alert', fn () => false);

        $this->assertFalse(KnownDevices::tracks($fortress));
    }

    public function test_a_sign_in_tracked_for_another_plugin_does_not_alert(): void
    {
        Notification::fake();

        app(PostAuthenticationFlow::class)->handle($this->createUser(), false, 'password');

        $this->assertNotNull(collect(app('cookie')->getQueuedCookies())->first(fn (Cookie $cookie) => str_ends_with($cookie->getName(), '_devices')));
        Notification::assertNothingSent();
    }
}
