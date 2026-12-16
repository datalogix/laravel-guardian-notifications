<?php

namespace Datalogix\GuardianNotifications\Framework\Livewire\Pages;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Livewire\Pages\Page;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianNotifications\Actions\SaveAlertPreferences;
use Datalogix\GuardianNotifications\Exceptions\AlertPreferencesException;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Illuminate\Database\Eloquent\Model;

class AlertPreferences extends Page
{
    /**
     * Whether the user gets each optional alert, by value.
     *
     * @var array<string, bool>
     */
    public array $enabled = [];

    public function mount(): void
    {
        $user = Guardian::user();

        $this->enabled = $user instanceof Model ? NotificationsPlugin::get()->getAlertPreferencesOf($user) : [];
    }

    /**
     * @return mixed
     */
    public function submit()
    {
        $user = Guardian::user();

        if (! $user instanceof Model) {
            return null;
        }

        try {
            app(SaveAlertPreferences::class)($user, $this->enabled);
        } catch (PasswordConfirmationException $exception) {
            return Guardian::redirectToPasswordConfirmation($exception, NotificationsPlugin::get()->getAlertPreferencesUrl());
        } catch (AlertPreferencesException $exception) {
            $this->flashFailure($exception);

            return null;
        }

        return NotificationsPlugin::get()->getAlertPreferencesFeature()->makeResponse();
    }

    protected function getViewData(): array
    {
        return [
            'alerts' => NotificationsPlugin::get()->getOptionalAlertLabels(),
        ];
    }
}
