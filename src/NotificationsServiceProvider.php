<?php

namespace Datalogix\GuardianNotifications;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\GuardianNotifications\Support\SecurityAlertSender;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class NotificationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadJsonTranslationsFrom(__DIR__.'/../resources/lang');
        $this->loadJsonTranslationsFrom($this->app->langPath('vendor/guardian-notifications'));
        $this->publishes([
            __DIR__.'/../resources/lang' => $this->app->langPath('vendor/guardian-notifications'),
        ], 'guardian-notifications-lang');

        Event::listen(AccountEventRecorded::class, fn (AccountEventRecorded $event) => app(SecurityAlertSender::class)->send($event));
    }
}
