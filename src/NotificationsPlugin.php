<?php

namespace Datalogix\GuardianNotifications;

use BackedEnum;
use Closure;
use Datalogix\Guardian\AbstractPlugin;
use Datalogix\Guardian\Contracts\AccountEventType;
use Datalogix\Guardian\Contracts\SecurityEventType;
use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Enums\Framework;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Registries\EventTypes;
use Datalogix\GuardianNotifications\Exceptions\NotificationsConfigurationException;
use Datalogix\GuardianNotifications\Features\AlertPreferencesFeature;
use Datalogix\GuardianNotifications\Framework\Inertia\Controllers\AlertPreferencesController;
use Datalogix\GuardianNotifications\Framework\Livewire\Pages\AlertPreferences as AlertPreferencesPage;
use Datalogix\GuardianNotifications\Support\Auth\AlertPreferences;
use Illuminate\Database\Eloquent\Model;

/**
 * Tells the users of a fortress of the security events of their account (what changes its security), by e-mail, in
 * the database notifications of Laravel, or with `sendUsing`: one instance each, made with `NotificationsPlugin::make(...)`.
 * With `alertPreferences`, users turn the optional ones off on a page of their own.
 */
class NotificationsPlugin extends AbstractPlugin
{
    /**
     * The logins from a new device, recorded by the devices plugin, which may not be installed.
     */
    protected const NEW_DEVICE_EVENT = 'logged_in_from_new_device';

    /**
     * The values of the events sent, in place of the recommended ones (`isNotifiedByDefault()`).
     *
     * @var array<int, string>|null
     */
    protected ?array $only = null;

    /**
     * The values of those sent besides them.
     *
     * @var array<int, string>
     */
    protected array $also = [];

    /**
     * The values of those never sent.
     *
     * @var array<int, string>
     */
    protected array $except = [];

    protected ?Closure $sender = null;

    /**
     * The alerts of each type a user gets in an hour, or false for all of them.
     */
    protected int|false $throttle = 3;

    /**
     * @var array<int, string>
     */
    protected array $channels = ['mail'];

    /**
     * The values of the alerts users may turn off.
     *
     * @var array<int, string>
     */
    protected array $optionalAlerts = [self::NEW_DEVICE_EVENT, AccountEvent::LoggedOutEverywhere->value];

    public function getId(): string
    {
        return 'notifications';
    }

    /**
     * Whether the fortress tells its users of this account event.
     */
    public static function sendsFor(Fortress $fortress, AccountEventType $event): bool
    {
        return static::enabledFor($fortress) && static::for($fortress)->sends($event);
    }

    protected function setUp(Fortress $fortress): void
    {
        Guardian::registerPages(Framework::Livewire, ['alert-preferences' => AlertPreferencesPage::class]);
        Guardian::registerPages(Framework::Inertia, ['alert-preferences' => AlertPreferencesController::class]);

        $fortress->feature(AlertPreferencesFeature::class);

        $fortress
            ->authenticatedPage('alert-preferences', 'Security alerts', order: 45)
            ->migration(dirname(__DIR__).'/database/migrations/2026_01_01_000700_create_alert_preferences_table.php', fn (): bool => $this->hasPreferences());

        $fortress
            ->sendsEmailsWhen('notifications', fn (): bool => ! $this->sender instanceof Closure && in_array('mail', $this->channels, true) && $this->sendsAny())
            ->notifiesUsersWhen('notifications', fn (AccountEventType $event, Fortress $fortress): bool => static::sendsFor($fortress, $event));
    }

    public function validate(Fortress $fortress): void
    {
        if (($unknown = array_diff($this->channels, ['mail', 'database'])) !== []) {
            throw NotificationsConfigurationException::unknownChannels($fortress->getId(), $unknown);
        }

        // The logins from a new device are recorded only by the devices plugin.
        $newDevice = app(EventTypes::class)->getAccountEvent(self::NEW_DEVICE_EVENT);

        if ($newDevice instanceof AccountEventType && $this->sends($newDevice) && ! $fortress->hasPlugin('devices')) {
            throw NotificationsConfigurationException::newDevicesWithoutTracking($fortress->getId());
        }

        if ($this->getAlertPreferencesFeature()->isEnabled()) {
            $fortress->ensurePasswordConfirmation('alertPreferences');
        }
    }

    /**
     * Only what is passed changes: calling it again keeps the rest. The security events each recommends
     * (`isNotifiedByDefault()`) are sent: `only` takes their place (`[]` sends none), `also` adds to them, like a login
     * from a new device (with the devices plugin), and `except` takes some out. `sendUsing` sends them instead, to
     * every user: fn (AccountEventRecorded $recorded, array $details), with the details joined by where it happened.
     * `channels` are those of Laravel they go through: `mail` and `database`. `optionalAlerts` lists those users may
     * turn off with `alertPreferences`. `throttle` is how many alerts of a type a user gets in an hour (3), so a burst
     * of paused logins doesn't flood the inbox; false sends all of them.
     *
     * @param  string|Closure|array<int, string>|false|null  $alertPreferencesRouteAction
     * @param  list<string>|null  $alertPreferencesAliases
     * @param  array<int, AccountEventType|string>|null  $only
     * @param  array<int, AccountEventType|string>|null  $also
     * @param  array<int, AccountEventType|string>|null  $except
     * @param  array<int, string>|null  $channels
     * @param  array<int, AccountEventType|string>|null  $optionalAlerts
     */
    public function configure(
        ?bool $alertPreferences = null,
        string|Closure|array|false|null $alertPreferencesRouteAction = null,
        ?string $alertPreferencesRouteSlug = null,
        ?string $alertPreferencesRouteName = null,
        string|Closure|null $alertPreferencesResponse = null,
        int|false|null $alertPreferencesMaxAttempts = null,
        BackedEnum|string|null $alertPreferencesLayout = null,
        ?array $alertPreferencesAliases = null,
        ?array $only = null,
        ?array $also = null,
        ?array $except = null,
        ?Closure $sendUsing = null,
        ?array $channels = null,
        ?array $optionalAlerts = null,
        int|false|null $throttle = null,
    ): static {
        $this->configureFeature($this->getAlertPreferencesFeature(), $alertPreferences, $alertPreferencesRouteAction, $alertPreferencesRouteSlug, $alertPreferencesRouteName, $alertPreferencesResponse, $alertPreferencesMaxAttempts, $alertPreferencesLayout, $alertPreferencesAliases);

        $this->only = $only === null ? $this->only : $this->eventValues($only);
        $this->also = $also === null ? $this->also : $this->eventValues($also);
        $this->except = $except === null ? $this->except : $this->eventValues($except);
        $this->sender = $sendUsing ?? $this->sender;
        $this->channels = $channels !== null ? array_values(array_unique($channels)) : $this->channels;
        $this->throttle = $throttle ?? $this->throttle;

        if ($optionalAlerts !== null) {
            $this->optionalAlerts = array_map(fn (AccountEventType|string $event): string => $event instanceof BackedEnum ? (string) $event->value : $event, $optionalAlerts);
        }

        return $this;
    }

    /**
     * @param  array<int, AccountEventType|string>  $events
     * @return array<int, string>
     */
    protected function eventValues(array $events): array
    {
        return array_map(fn (AccountEventType|string $event): string => (string) app(EventTypes::class)->accountEventFrom($event)->value, array_values($events));
    }

    /**
     * Only the security events: the other account events are never told.
     */
    public function sends(AccountEventType $event): bool
    {
        if (! $event instanceof SecurityEventType || ! $event->isSecurityEvent()) {
            return false;
        }

        $value = (string) $event->value;
        $isRecommended = $this->only === null ? $event->isNotifiedByDefault() : in_array($value, $this->only, true);

        return ($isRecommended || in_array($value, $this->also, true)) && ! in_array($value, $this->except, true);
    }

    public function sendsAny(): bool
    {
        return collect(app(EventTypes::class)->accountEvents())->contains(fn (AccountEventType $event): bool => $this->sends($event));
    }

    public function getSender(): ?Closure
    {
        return $this->sender;
    }

    public function getThrottle(): int|false
    {
        return $this->throttle;
    }

    /**
     * @return array<int, string>
     */
    public function getChannels(): array
    {
        return $this->channels;
    }

    public function getAlertPreferencesFeature(): AlertPreferencesFeature
    {
        return $this->fortress->getFeature(AlertPreferencesFeature::class);
    }

    public function hasPreferences(): bool
    {
        return $this->getAlertPreferencesFeature()->isEnabled();
    }

    public function getAlertPreferencesUrl(): ?string
    {
        return $this->getAlertPreferencesFeature()->getUrl();
    }

    /**
     * Those users may turn off: the optional alerts the fortress sends.
     *
     * @return array<string, SecurityEventType>
     */
    public function getOptionalAlerts(): array
    {
        $alerts = [];

        foreach ($this->optionalAlerts as $value) {
            $event = app(EventTypes::class)->getAccountEvent($value);

            if ($event instanceof SecurityEventType && $this->sends($event)) {
                $alerts[$value] = $event;
            }
        }

        return $alerts;
    }

    /**
     * Whether the user turned this alert off, on the page of the preferences: never one that is not optional.
     */
    public function isMutedBy(Model $user, AccountEventType $event): bool
    {
        return $this->hasPreferences()
            && array_key_exists((string) $event->value, $this->getOptionalAlerts())
            && app(AlertPreferences::class)->isMutedBy($user, (string) $event->value);
    }

    /**
     * The label of each optional alert, by value, as the page lists them.
     *
     * @return array<string, string>
     */
    public function getOptionalAlertLabels(): array
    {
        return array_map(fn (SecurityEventType $event): string => $event->label(), $this->getOptionalAlerts());
    }

    /**
     * Whether the user gets each optional alert, by value.
     *
     * @return array<string, bool>
     */
    public function getAlertPreferencesOf(Model $user): array
    {
        $muted = app(AlertPreferences::class)->mutedBy($user);

        return array_map(fn (SecurityEventType $event): bool => ! in_array((string) $event->value, $muted, true), $this->getOptionalAlerts());
    }
}
