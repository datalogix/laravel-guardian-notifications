<?php

namespace Datalogix\GuardianNotifications\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianDevices\Enums\DeviceAccountEvent;
use Datalogix\GuardianNotifications\Framework\Inertia\Controllers\AlertPreferencesController;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

it('renders the optional alerts and whether each is on', function () {
    $this->actingAs($this->createUser());
    Guardian::markPasswordConfirmed();

    $this->assertInertiaPage($this->inertiaGet('/account/alerts'), 'Guardian/AlertPreferences', [
        'enabled' => [DeviceAccountEvent::LoggedInFromNewDevice->value => true, AccountEvent::LoggedOutEverywhere->value => true],
        'endpoints.submit' => url('/account/alerts'),
    ]);
});

test('submitting saves them', function () {
    $user = $this->createUser();
    $this->actingAs($user);
    Guardian::markPasswordConfirmed();
    $this->inertiaGet('/account/alerts');

    $this->inertiaPost('/account/alerts', ['enabled' => [DeviceAccountEvent::LoggedInFromNewDevice->value => false, AccountEvent::LoggedOutEverywhere->value => true]])
        ->assertRedirect(url('/account/alerts'));

    expect(NotificationsPlugin::get()->getAlertPreferencesOf($user))
        ->toBe([DeviceAccountEvent::LoggedInFromNewDevice->value => false, AccountEvent::LoggedOutEverywhere->value => true]);
});

test('without a user nothing is saved', function () {
    $response = app(AlertPreferencesController::class)->submit(Request::create('/account/alerts', 'POST'));

    expect($response)->toBeInstanceOf(RedirectResponse::class);
});

test('submitting sends to the password confirmation', function () {
    $user = $this->createUser();
    $this->actingAs($user);

    // Called directly, past the middleware of the route: the action checks it again.
    $response = app(AlertPreferencesController::class)->submit(Request::create('/account/alerts', 'POST', ['enabled' => []]));

    expect($response)->toBeInstanceOf(RedirectResponse::class)
        ->and($response->getTargetUrl())->toBe(url('/confirm-password'))
        ->and(NotificationsPlugin::get()->getAlertPreferencesOf($user))->toBe([DeviceAccountEvent::LoggedInFromNewDevice->value => true, AccountEvent::LoggedOutEverywhere->value => true]);
});

test('the page asks to confirm the password first', function () {
    $this->actingAs($this->createUser());

    $this->inertiaGet('/account/alerts')->assertRedirect(url('/confirm-password'));
});
