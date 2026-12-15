# Notifications

Notifications for Laravel Guardian: the security events, sent to the user by e-mail or another way.

## Installation

```bash
composer require datalogix/laravel-guardian-notifications
```

```php
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianNotifications\NotificationsPlugin;

Guardian::registerFortress(Fortress::make()->product()->default()->plugin(NotificationsPlugin::make()));
```

Run `php artisan migrate` when you turn on the [preferences](#preferences).

## What is sent

The [security events](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#security-events) of Guardian and of the other plugins, each with when, from which IP address and from which browser it happened. Each event says whether it is sent by default:

| Event of Guardian           | Default | When                                                                                                                                   |
| --------------------------- | ------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| `password_changed`          | on      | The password was changed                                                                                                               |
| `password_reset`            | on      | The password was reset                                                                                                                 |
| `login_paused`              | on      | Too many failed logins on the account                                                                                                  |
| `logged_out_everywhere`     | off     | The application logged the user out everywhere                                                                                         |
| `logged_in_from_new_device` | off     | A login from a new browser, with the [devices plugin](https://github.com/datalogix/laravel-guardian-devices/blob/main/docs/devices.md) |

Choose others by enum case or value:

```php
use Datalogix\Guardian\Enums\AccountEvent;

NotificationsPlugin::make(also: ['logged_in_from_new_device'])     // the default ones and this
NotificationsPlugin::make(except: [AccountEvent::PasswordReset])   // the default ones but this
NotificationsPlugin::make(only: [AccountEvent::PasswordChanged])   // this alone
NotificationsPlugin::make(only: [])                                // none
```

- `except` wins over `only` and `also`. An unknown value throws.
- `logged_in_from_new_device` needs `DevicesPlugin` on the same fortress, or validating the fortresses throws.
- An event recorded with `notifyUser: false` is never sent.
- A user gets at most 3 alerts of each type an hour, per fortress. The others are skipped.

`php artisan about` warns when a fortress sends none. `NotificationsPlugin::sendsFor($fortress, $event)` tells whether it sends one.

## How it is sent

By e-mail, in the language of the user (`HasLocalePreference`) or of the request, on `guardian.queues.mail`. Users without an e-mail get nothing.

`channels` adds Laravel's `database` channel, which needs its `notifications` table and reaches users without an e-mail too:

```php
NotificationsPlugin::make(channels: ['mail', 'database'])
```

It keeps the `event`, `title`, `lines`, `details` and `action`.

To send them another way, to every user, in place of the channels:

```php
use Datalogix\Guardian\Events\AccountEventRecorded;

NotificationsPlugin::make(sendUsing: function (AccountEventRecorded $recorded, array $details) {
    $recorded->user->notify(new SecurityAlertSms($recorded->type, $details));
})
```

`$details` are those of the event, with `time`, `ip` and `device`. It runs at once: queue what you send.

To change the e-mail, [bind a subclass](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#changing-a-notification) of `SecurityAlertNotification`, overriding `subject()`, `lines()` or `toMail()`. Its constructor takes `$event`, `$details`, `$forgotPasswordUrl`, `$action` and `$channels`.

## Preferences

`alertPreferences: true` adds a page at `/account/alerts` where users turn off the optional alerts. The others always come:

```php
NotificationsPlugin::make(also: ['logged_in_from_new_device'], alertPreferences: true)
NotificationsPlugin::make(alertPreferences: true, optionalAlerts: ['oauth_linked'])
```

The data export of a user includes what it turned off (`notifications.muted_alerts`).

## Options

| Option             | Default                                              | Description                                  |
| ------------------ | ---------------------------------------------------- | -------------------------------------------- |
| `only`             | the recommended                                      | The only events sent                         |
| `also`             | none                                                 | Events sent besides them                     |
| `except`           | none                                                 | Events never sent                            |
| `channels`         | `['mail']`                                           | `mail` and `database`                        |
| `sendUsing`        | none                                                 | Sends them in place of the channels          |
| `throttle`         | `3`                                                  | Alerts of each type an hour, `false` for all |
| `alertPreferences` | `false`                                              | The page of the preferences                  |
| `optionalAlerts`   | `logged_in_from_new_device`, `logged_out_everywhere` | The alerts users may turn off                |

The page also takes `alertPreferencesRouteSlug`, `alertPreferencesMaxAttempts` (10 a minute)...: see [the options of a page](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#the-options-of-a-page).

The table is `guardian-notifications.tables.alert_preferences` (`guardian_alert_preferences`). Change it only before migrating, as the rollback reads it.

## Pages

| Key                 | Livewire component | Inertia page                |
| ------------------- | ------------------ | --------------------------- |
| `alert-preferences` | `AlertPreferences` | `Guardian/AlertPreferences` |

## Documentation

- [Using a plugin](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#using-a-plugin)
- [Publishing](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#publishing): `guardian-notifications-config` and `guardian-notifications-lang`
