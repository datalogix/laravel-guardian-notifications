<?php

namespace Datalogix\GuardianNotifications;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Events\CollectingUserData;
use Datalogix\Guardian\Events\ForgettingUserData;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Plugins\RegistersPluginFiles;
use Datalogix\GuardianNotifications\Support\Auth\AlertPreferences;
use Datalogix\GuardianNotifications\Support\SecurityAlertSender;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class NotificationsServiceProvider extends ServiceProvider
{
    use RegistersPluginFiles;

    public function register(): void
    {
        $this->registerPluginFiles('guardian-notifications', dirname(__DIR__));

        $this->app->scoped(AlertPreferences::class);
    }

    public function boot(): void
    {
        Event::listen(AccountEventRecorded::class, fn (AccountEventRecorded $event) => app(SecurityAlertSender::class)->send($event));

        Event::listen(CollectingUserData::class, function (CollectingUserData $event): void {
            if (($muted = app(AlertPreferences::class)->mutedBy($event->user)) !== []) {
                $event->addSection('notifications', ['muted_alerts' => $muted]);
            }
        });

        Event::listen(ForgettingUserData::class, fn (ForgettingUserData $event): bool => $event->secretsOnly || app(AlertPreferences::class)->forget($event->user));

        // Recorded either way: with every alert off, a changed password goes unnoticed.
        AboutCommand::add('Guardian', fn () => collect(Guardian::getFortresses())
            ->filter(fn (Fortress $fortress): bool => $fortress->hasPlugin(NotificationsPlugin::class))
            ->mapWithKeys(fn (Fortress $fortress): array => ["Fortress {$fortress->getId()} security events" => NotificationsPlugin::for($fortress)->sendsAny()
                ? 'users are notified'
                : '<fg=yellow;options=bold>recorded, nothing notifies the users</>'])
            ->all());
    }
}
