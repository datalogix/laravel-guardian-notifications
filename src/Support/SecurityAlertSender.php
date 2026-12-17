<?php

namespace Datalogix\GuardianNotifications\Support;

use Datalogix\Guardian\Contracts\SecurityEventType;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Support\Database\AuthenticatableType;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\Guardian\Support\Requests\DeviceName;
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;
use Datalogix\GuardianNotifications\NotificationsPlugin;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

class SecurityAlertSender
{
    /**
     * Tells the user of a security event the fortress sends, unless it is only to be kept: with its sender, or by e-mail.
     */
    public function send(AccountEventRecorded $recorded): void
    {
        $event = $recorded->type;

        if (! $recorded->notifyUser || ! $event instanceof SecurityEventType || ! NotificationsPlugin::sendsFor($recorded->fortress, $event)) {
            return;
        }

        $plugin = NotificationsPlugin::for($recorded->fortress);

        if ($plugin->isMutedBy($recorded->user, $event) || $this->isThrottled($recorded, $plugin->getThrottle())) {
            return;
        }

        $details = $this->details($recorded);
        $sender = $plugin->getSender();

        if ($sender instanceof \Closure) {
            rescue(fn () => $sender($recorded, $details));

            return;
        }

        $channels = $plugin->getChannels();
        // From the container, so the application can bind its own subclass.
        $notification = fn (array $channels) => app(SecurityAlertNotification::class, [
            'event' => $event,
            'details' => $details,
            'forgotPasswordUrl' => $recorded->fortress->getForgotPasswordFeature()->getEmailUrl(),
            'action' => $event->action($details, $recorded->fortress),
            'channels' => $channels,
        ])->locale($this->locale($recorded->user));

        if ($recorded->mailTo === null) {
            $this->notify($recorded->user, $notification($channels));

            return;
        }

        // The e-mail goes to the address given, like the one the account had; the rest still to the user.
        if (in_array('mail', $channels, true)) {
            $this->notify(Notification::route('mail', $recorded->mailTo), $notification(['mail']));
        }

        if (($others = array_values(array_diff($channels, ['mail']))) !== []) {
            $this->notify($recorded->user, $notification($others));
        }
    }

    /**
     * That of the user, also for the address given, or that of the request: a queued notification no longer has it.
     */
    protected function locale(Model $user): string
    {
        $preferred = $user instanceof HasLocalePreference ? $user->preferredLocale() : null;

        return filled($preferred) ? $preferred : app()->getLocale();
    }

    /**
     * Counts the alert, and whether the user already got as many of its type this hour: the event is still
     * recorded, only the alert is skipped.
     */
    protected function isThrottled(AccountEventRecorded $recorded, int|false $maxAttempts): bool
    {
        if ($maxAttempts === false) {
            return false;
        }

        $key = 'guardian-notifications:'.sha1(implode('|', [
            $recorded->fortress->getId(),
            AuthenticatableType::of($recorded->user),
            UserAttributes::keyOf($recorded->user),
            $recorded->type->value,
        ]));

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            return true;
        }

        RateLimiter::hit($key, 3600);

        return false;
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
            'time' => $recorded->occurredAt->toIso8601String(),
            'ip' => $recorded->ipAddress,
            'device' => DeviceName::fromUserAgent($recorded->userAgent),
        ], filled(...))];
    }

    /**
     * Only through the channels the notifiable has, like an e-mail column for the e-mail (see `via()`). What
     * it alerts about already happened, so a failure to send is reported instead of thrown.
     */
    protected function notify(Model|AnonymousNotifiable $notifiable, BaseNotification $notification): void
    {
        if ($notification->via($notifiable) === []) { // @phpstan-ignore method.notFound (every notification has one: Laravel sends through it)
            return;
        }

        rescue(fn () => $notifiable->notify($notification));
    }
}
