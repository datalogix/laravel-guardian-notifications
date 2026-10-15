# Laravel Guardian Notifications

> Notifications for [Laravel Guardian](https://github.com/datalogix/laravel-guardian): the security events, sent by e-mail or another way.

## Installation

```bash
composer require datalogix/laravel-guardian-notifications
```

Add the plugin to each fortress whose users are told:

```php
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianNotifications\NotificationsPlugin;

Guardian::registerFortress(Fortress::make()->product()->default()->plugin(NotificationsPlugin::make()));
```

Its options are the named arguments of `make()`. `NotificationsPlugin::get()` is the plugin of the current fortress, and `NotificationsPlugin::for($fortress)` the one of a given fortress. `configure()` changes its options later, with the same arguments: only those passed change.

## Security events

The security events are the account events that change the security of an account: the cases of an enum implementing `SecurityEventType` whose `isSecurityEvent()` is true. The plugin listens to `AccountEventRecorded` and tells the users of those of Guardian and of the other plugins with an e-mail; the other account events are never sent, and neither is one recorded only to be kept (`recordAccountEvent(..., tellUser: false)`):

- their password is changed or reset;
- signing in with the password is paused, after the failed attempts the fortress allows on an account;
- they sign in from a browser they never signed in from, when you turn it on (`newDevice: true`): every user gets one the first time they sign in after that;
- the application signs them out everywhere (`signedOutEverywhere: true`), when you turn it on: it is off by default;
- and what the other plugins tell, turned on and off like these.

Those about what the user may not have done end asking to reset the password, with a link to the password reset when the fortress has it. Those about what the application did, like `signedOutEverywhere`, don't, and neither do those where a reset would not help: they ask to contact you instead.

`php artisan about` shows, for each fortress with the plugin, that its users are told, unless every alert is off.

Turn off the ones you don't want, or turn them all off. `alert()` takes any security event, of Guardian or of a plugin, by its enum case or its value. Each call changes only what it passes, so `->withoutAlerts()->configure(newDevice: true)` sends that one alone:

```php
use Datalogix\Guardian\Enums\AccountEvent;

NotificationsPlugin::make(passwordChanged: false, newDevice: true)
NotificationsPlugin::make()->alert(AccountEvent::PasswordReset, false)
NotificationsPlugin::make()->withoutAlerts()
```

Each one says when, from which IP address and from which device (like "Chrome on Windows") it happened, read from the `time`, `ipAddress` and `userAgent` of `AccountEventRecorded`. They are queued like any notification: set `guardian.queues.mail.connection` and `queue` to choose where. A failure to send is reported, and doesn't undo what the user did.

To change the e-mail, translate its lines, or bind your own subclass of `SecurityAlertNotification`, overriding `subject()`, `lines()` or `toMail()`. It is made with named arguments: keep those of the constructor (`$event`, `$details`, `$forgotPasswordUrl`, `$action`):

```php
use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;

class AcmeSecurityAlertNotification extends SecurityAlertNotification
{
    protected function subject(): string
    {
        return '[Acme] '.parent::subject();
    }
}

$this->app->bind(SecurityAlertNotification::class, AcmeSecurityAlertNotification::class);
```

Users without an e-mail, like the ones who sign in with a CPF or a username, get nothing by default, unless the event is recorded with another address (`mailTo`). To send the security events another way, to every user, use `sendUsing` (it replaces the e-mail):

```php
use Datalogix\Guardian\Contracts\SecurityEventType;
use Datalogix\Guardian\Fortress;

NotificationsPlugin::make(sendUsing: function ($user, SecurityEventType $event, array $details, Fortress $fortress) {
    $user->notify(new SecurityAlertSms($event, $details));
})
```

The details are those the event was recorded with, joined by `time` (ISO 8601), `ip` and `device` when they are known: see the account events of Guardian.

## Translations

The e-mail is in English, and the plugin ships a Brazilian Portuguese translation. Publish it to `lang/vendor/guardian-notifications`:

```bash
php artisan vendor:publish --tag=guardian-notifications-lang
```

## Testing

```bash
composer test
```

During development, the core is installed from `../laravel-guardian` through a path repository.
