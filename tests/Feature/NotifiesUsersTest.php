<?php

namespace Datalogix\GuardianNotifications\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Illuminate\Support\Facades\Artisan;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(NotificationsPlugin::make())]);
});

test('about says the users are notified', function () {
    Artisan::call('about', ['--only' => 'guardian', '--json' => true]);

    expect(json_decode(Artisan::output(), true)['guardian']['fortress_default_security_events'])->toBe('users are notified');
});
