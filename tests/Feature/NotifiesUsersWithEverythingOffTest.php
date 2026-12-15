<?php

namespace Datalogix\GuardianNotifications\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Illuminate\Support\Facades\Artisan;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(NotificationsPlugin::make(only: []))]);
});

test('with every alert off nothing notifies them', function () {
    Artisan::call('about', ['--only' => 'guardian', '--json' => true]);

    expect(json_decode(Artisan::output(), true)['guardian']['fortress_default_security_events'])->toBe('recorded, nothing notifies the users');
});
