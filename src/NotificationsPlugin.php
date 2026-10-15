<?php

namespace Datalogix\GuardianNotifications;

use Closure;
use Datalogix\Guardian\Contracts\AccountEventType;
use Datalogix\Guardian\Contracts\SecurityEventType;
use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\EventTypes;
use Datalogix\GuardianPluginKit\AbstractPlugin;
use Datalogix\GuardianPluginKit\Enums\DeviceAccountEvent;
use Datalogix\GuardianPluginKit\Support\KnownDevices;

/**
 * Tells the users of a fortress of the security events of their account (what changes its security), by e-mail or with
 * `sendUsing`: one instance each, made with `NotificationsPlugin::make(...)`.
 */
class NotificationsPlugin extends AbstractPlugin
{
    protected Fortress $fortress;

    /**
     * Turned on or off by value; the others follow `isSentByDefault()`, or are off after `withoutAlerts()`.
     *
     * @var array<string, bool>
     */
    protected array $switches = [];

    protected bool $offByDefault = false;

    protected ?Closure $sender = null;

    /**
     * Takes what `configure()` takes.
     */
    public function __construct(
        ?bool $passwordChanged = null,
        ?bool $passwordReset = null,
        ?bool $newDevice = null,
        ?bool $loginFailures = null,
        ?bool $signedOutEverywhere = null,
        ?Closure $sendUsing = null,
    ) {
        $this->configure(...array_filter(get_defined_vars(), fn ($value) => $value !== null));
    }

    public function getId(): string
    {
        return 'notifications';
    }

    public static function for(Fortress $fortress): static
    {
        return $fortress->getPlugin(static::class);
    }

    /**
     * Whether the fortress tells its users of this account event.
     */
    public static function sendsFor(Fortress $fortress, AccountEventType $event): bool
    {
        return $fortress->hasPlugin(static::class) && static::for($fortress)->sends($event);
    }

    public function register(Fortress $fortress): void
    {
        $this->fortress = $fortress;

        KnownDevices::trackWhen($fortress, 'new-device-alert', fn () => $this->sends(DeviceAccountEvent::NewDevice));

        $fortress->tellsUsersWhen('notifications', fn () => collect(app(EventTypes::class)->accountEvents())->contains(fn (AccountEventType $event) => $this->sends($event)));
    }

    /**
     * All are sent by default, but `newDevice`: a sign-in from a browser the user never signed in from (every
     * user gets one the first time), and those the application causes, like `signedOutEverywhere`. Only what is
     * passed changes: calling it again keeps the rest. `sendUsing` sends them instead of the e-mail, to every
     * user: fn ($user, $event, $details, $fortress).
     */
    public function configure(
        ?bool $passwordChanged = null,
        ?bool $passwordReset = null,
        ?bool $newDevice = null,
        ?bool $loginFailures = null,
        ?bool $signedOutEverywhere = null,
        ?Closure $sendUsing = null,
    ): static {
        $changes = array_filter([
            AccountEvent::PasswordChanged->value => $passwordChanged,
            AccountEvent::PasswordReset->value => $passwordReset,
            DeviceAccountEvent::NewDevice->value => $newDevice,
            AccountEvent::LoginFailures->value => $loginFailures,
            AccountEvent::SignedOutEverywhere->value => $signedOutEverywhere,
        ], fn (?bool $on) => $on !== null);

        foreach ($changes as $event => $on) {
            $this->switches[$event] = $on;
        }

        $this->sender = $sendUsing ?? $this->sender;

        return $this;
    }

    /**
     * Any security event, of Guardian or of a plugin, by its enum case or its value.
     */
    public function alert(AccountEventType|string $event, bool $on = true): static
    {
        $this->switches[app(EventTypes::class)->accountEventFrom($event)->value] = $on;

        return $this;
    }

    public function withoutAlerts(): static
    {
        $this->switches = [];
        $this->offByDefault = true;

        return $this;
    }

    /**
     * Only the security events: the other account events are never told.
     */
    public function sends(AccountEventType $event): bool
    {
        if (! $event instanceof SecurityEventType || ! $event->isSecurityEvent()) {
            return false;
        }

        return $this->switches[$event->value] ?? (! $this->offByDefault && $event->isSentByDefault());
    }

    public function getSender(): ?Closure
    {
        return $this->sender;
    }

    public function getFortress(): Fortress
    {
        return $this->fortress;
    }
}
