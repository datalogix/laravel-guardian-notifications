## Laravel Guardian Notifications

`datalogix/laravel-guardian-notifications` sends the security events of Guardian and its plugins (password changed or reset, login paused, new device...) to the user, by e-mail or the database channel.

- Add it per fortress with `->plugin(NotificationsPlugin::make(...))`. For new-device alerts (`also: ['logged_in_from_new_device']`), add `DevicesPlugin::make()` (`laravel-guardian-devices`) to the same fortress, or validating the fortresses throws.
- `only`, `also` and `except` choose the security events sent, of Guardian and of the plugins, by enum case or value; `only: []` sends none.
- `throttle` (3 of each type an hour, `false` for no limit); `channels: ['mail', 'database']` (needs `php artisan make:notifications-table`).
- `alertPreferences: true` adds `/account/alerts` where users turn off the `optionalAlerts`, behind the password confirmation (the fortress needs `passwordConfirmation()`); run `php artisan migrate` then.
- Alerts are queued on `guardian.queues.mail`. To change the e-mail, bind a subclass of `SecurityAlertNotification`.

@verbatim
```php
use Datalogix\GuardianDevices\DevicesPlugin;
use Datalogix\GuardianNotifications\NotificationsPlugin;

Fortress::make()->product()->default()->plugins([DevicesPlugin::make(), NotificationsPlugin::make(also: ['logged_in_from_new_device'])]);
```
@endverbatim
