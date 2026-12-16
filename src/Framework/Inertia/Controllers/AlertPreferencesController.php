<?php

namespace Datalogix\GuardianNotifications\Framework\Inertia\Controllers;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Inertia\Controllers\PageController;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianNotifications\Actions\SaveAlertPreferences;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AlertPreferencesController extends PageController
{
    protected static function page(): string
    {
        return 'alert-preferences';
    }

    protected function props(Request $request): array
    {
        $user = Guardian::user();
        $plugin = NotificationsPlugin::get();

        return [
            'alerts' => $plugin->getOptionalAlertLabels(),
            'enabled' => $user instanceof Model ? $plugin->getAlertPreferencesOf($user) : [],
        ];
    }

    /**
     * @return mixed
     */
    public function submit(Request $request)
    {
        $user = Guardian::user();

        if (! $user instanceof Model) {
            return back();
        }

        try {
            app(SaveAlertPreferences::class)($user, (array) $request->input('enabled', []));
        } catch (PasswordConfirmationException $exception) {
            return Guardian::redirectToPasswordConfirmation($exception, NotificationsPlugin::get()->getAlertPreferencesUrl());
        }

        return $this->respond(NotificationsPlugin::get()->getAlertPreferencesFeature()->makeResponse(), $request);
    }
}
