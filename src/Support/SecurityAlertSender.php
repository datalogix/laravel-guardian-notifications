<?php

namespace Datalogix\GuardianNotifications\Support;

use Datalogix\Guardian\Contracts\SecurityEventType;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Support\UserAttributes;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Datalogix\GuardianPluginKit\Support\DeviceName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Notification;

class SecurityAlertSender
{
    /**
     * Tells the user of a security event the fortress sends, unless it is only to be kept: with its sender, or by e-mail.
     */
    public function send(AccountEventRecorded $recorded): void
    {
        $event = $recorded->event;

        if (! $recorded->tellUser || ! $event instanceof SecurityEventType || ! NotificationsPlugin::sendsFor($recorded->fortress, $event)) {
            return;
        }

        $details = $this->details($recorded);
        $sender = NotificationsPlugin::for($recorded->fortress)->getSender();

        if ($sender !== null) {
            rescue(fn () => $sender($recorded->user, $event, $details, $recorded->fortress));

            return;
        }

        // From the container, so the application can bind its own subclass.
        $this->notify($recorded->mailTo !== null ? Notification::route('mail', $recorded->mailTo) : $recorded->user, app(SecurityAlertNotification::class, [
            'event' => $event,
            'details' => $details,
            'forgotPasswordUrl' => $recorded->fortress->getForgotPasswordFeature()->getUrl(),
            'action' => $event->action($details, $recorded->fortress),
        ]));
    }

    /**
     * The details of the event joined by where it happened, as strings: a queued notification no longer has
     * the request.
     *
     * @return array<string, string|int>
     */
    protected function details(AccountEventRecorded $recorded): array
    {
        return [...$recorded->details, ...array_filter([
            'time' => $recorded->time->toIso8601String(),
            'ip' => $recorded->ipAddress,
            'device' => DeviceName::fromUserAgent($recorded->userAgent),
        ], filled(...))];
    }

    /**
     * Only users with somewhere to send it, like an e-mail column, or the address given. What it
     * alerts about already happened, so a failure to send is reported instead of thrown.
     */
    protected function notify(Model|AnonymousNotifiable $notifiable, BaseNotification $notification): void
    {
        if ($notifiable instanceof Model && ! UserAttributes::canReceiveMail($notifiable)) {
            return;
        }

        rescue(fn () => $notifiable->notify($notification));
    }
}
