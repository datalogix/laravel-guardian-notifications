# Notifications

> Notifications for [Laravel Guardian](https://github.com/datalogix/laravel-guardian): the security events, sent to the user by e-mail or another way.

## Installation

```bash
composer require datalogix/laravel-guardian-notifications
```

```php
use Datalogix\GuardianNotifications\NotificationsPlugin;

Fortress::make()->product()->default()->plugin(NotificationsPlugin::make());
```

Run `php artisan migrate` once `alertPreferences` is on: the [preferences](#preferences) have a table.

- Sending `logged_in_from_new_device` needs the [devices plugin](https://github.com/datalogix/laravel-guardian-devices/blob/main/docs/devices.md) on the fortress. Without it, validating the fortresses throws a `NotificationsConfigurationException`, as it does for a channel other than `mail` and `database`.
- The [preferences](#preferences) ask for the password to be confirmed: with `alertPreferences`, the fortress needs `passwordConfirmation()`, which every preset has, or a `PasswordConfirmationConfigurationException` is thrown.

## What is sent

The [security events](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#security-events) of Guardian and of the other plugins, each with when, from which IP address and from which browser it happened. By default, those sent by default:

| Event of Guardian       | Default | When                                           |
| ----------------------- | ------- | ---------------------------------------------- |
| `password_changed`      | on      | The password was changed                       |
| `password_reset`        | on      | The password was reset                         |
| `login_paused`          | on      | Too many failed logins on the account          |
| `logged_out_everywhere` | off     | The application logged the user out everywhere |

Those of the plugins are listed under "Account events" in their docs, like `email_changed` of the [account plugin](https://github.com/datalogix/laravel-guardian-account/blob/main/docs/account.md) (on) or `logged_in_from_new_device` of the [devices plugin](https://github.com/datalogix/laravel-guardian-devices/blob/main/docs/devices.md) (off).

Choose others by enum case or value:

```php
use Datalogix\Guardian\Enums\AccountEvent;

NotificationsPlugin::make(also: ['logged_in_from_new_device'])     // those sent by default and this
NotificationsPlugin::make(except: [AccountEvent::PasswordReset])   // those sent by default but this
NotificationsPlugin::make(only: [AccountEvent::PasswordChanged])   // this alone
NotificationsPlugin::make(only: [])                                // none
```

- `except` wins over `only` and `also`. An unknown value throws.
- An event recorded with `notifyUser: false` is never sent.
- A user gets at most `throttle` (3) alerts of each type an hour, per fortress. The others are skipped; the event is still recorded.

`php artisan about` warns when a fortress sends none. `NotificationsPlugin::sendsFor($fortress, $event)` tells whether it sends one. The plugin tells the fortress too (`notifiesUsersWhen()`), so other plugins can rely on `$fortress->notifiesUsersOf($event)`, like the account plugin requiring `email_changed`.

## How it is sent

By e-mail, in the language of the user (`HasLocalePreference`) or of the request, on `guardian.queues.mail` (see [the configuration of Guardian](https://github.com/datalogix/laravel-guardian/blob/main/docs/fortresses.md#configuration)). Users without an e-mail get nothing. An event recorded with `mailTo`, like `email_changed`, goes to that address by e-mail, and to the user by the other channels.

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

- `$details` are those of the event, with `time`, `ip` and `device`.
- **Send to `$recorded->mailTo` when it is set**: `email_changed` must reach the old address, not the new one, which may be an attacker's.
- It runs at once: queue what you send. An exception it throws is reported, not thrown.

## Preferences

`alertPreferences: true` adds a [page](#pages) where users turn off the optional alerts. The others always come. Only the optional alerts the fortress sends are listed: both default ones, `logged_in_from_new_device` and `logged_out_everywhere`, are not sent by default, so `alertPreferences: true` alone gives a page with nothing to turn off. Send them with `also`:

```php
NotificationsPlugin::make(also: ['logged_in_from_new_device'], alertPreferences: true)
NotificationsPlugin::make(alertPreferences: true, optionalAlerts: ['oauth_linked'])
```

`optionalAlerts` replaces the list, by enum case or value. A value the fortress doesn't send is left out, unknown ones too.

The page and saving it ask for the password to be confirmed recently, like the other pages changing the security of the account: someone in a stolen session can't silence the alerts, like that of a new device, before doing anything else unseen.

The data export of a user includes what it turned off (`notifications.muted_alerts`).

## Options

| Option             | Default                                                  |                                                                  |
| ------------------ | -------------------------------------------------------- | ---------------------------------------------------------------- |
| `only`             | `null`                                                   | The only events sent; `null` sends those sent by default         |
| `also`             | none                                                     | Events sent besides them                                         |
| `except`           | none                                                     | Events never sent                                                |
| `channels`         | `['mail']`                                               | `mail` and `database` ([more](#how-it-is-sent))                  |
| `sendUsing`        | none                                                     | Sends them in place of the channels ([more](#how-it-is-sent))    |
| `throttle`         | `3`                                                      | Alerts of each type a user gets an hour, or `false` for no limit |
| `alertPreferences` | `false`                                                  | The page of the [preferences](#preferences)                      |
| `optionalAlerts`   | `['logged_in_from_new_device', 'logged_out_everywhere']` | The alerts users may turn off                                    |

The page also takes the other options starting with `alertPreferences`: see [the options of a page](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#the-options-of-a-page). `alertPreferencesMaxAttempts` is `10` a minute.

## Pages

| Key                 | Path              | Route name            | Menu                  | URL                                                    |
| ------------------- | ----------------- | --------------------- | --------------------- | ------------------------------------------------------ |
| `alert-preferences` | `/account/alerts` | `auth.account.alerts` | "Security alerts", 45 | `NotificationsPlugin::get()->getAlertPreferencesUrl()` |

The page lists the optional alerts, to turn them on or off, and is listed in the [pages of a logged-in user](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#pages-of-a-logged-in-user). Its Livewire component is `AlertPreferences`, and its Inertia page `Guardian/AlertPreferences`.

## Notifications

| Notification                | Sent when                                       | Constructor                                                        | Queue                  |
| --------------------------- | ----------------------------------------------- | ------------------------------------------------------------------ | ---------------------- |
| `SecurityAlertNotification` | A security event the fortress sends is recorded | `$event`, `$details`, `$forgotPasswordUrl`, `$action`, `$channels` | `guardian.queues.mail` |

Override `subject()`, `lines()` or `toMail()`. See [changing a notification](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#changing-a-notification).

## Configuration

| Key                        | Default                      |                                              |
| -------------------------- | ---------------------------- | -------------------------------------------- |
| `tables.alert_preferences` | `guardian_alert_preferences` | The table, on `guardian.database_connection` |

Don't rename the table after migrating: the rollback reads this name.

## Publishing

It publishes with [the tags of Guardian](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#publishing), plus `guardian-notifications-config` and `guardian-notifications-lang`.
