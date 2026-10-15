<?php

namespace Datalogix\GuardianNotifications\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianNotifications\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Illuminate\Support\Facades\Artisan;

class TellsUsersTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(NotificationsPlugin::make())];
    }

    protected function withEverythingOff(): array
    {
        return [Fortress::make()->basic()->plugin(NotificationsPlugin::make()->withoutAlerts())];
    }

    public function test_about_says_the_users_are_told(): void
    {
        Artisan::call('about', ['--only' => 'guardian', '--json' => true]);

        $this->assertSame('told to the users', json_decode(Artisan::output(), true)['guardian']['fortress_default_security_events']);
    }

    #[WithFortresses('withEverythingOff')]
    public function test_with_every_alert_off_nothing_tells_them(): void
    {
        Artisan::call('about', ['--only' => 'guardian', '--json' => true]);

        $this->assertSame('recorded, nothing tells the users', json_decode(Artisan::output(), true)['guardian']['fortress_default_security_events']);
    }
}
