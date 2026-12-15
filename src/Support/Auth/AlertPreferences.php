<?php

namespace Datalogix\GuardianNotifications\Support\Auth;

use Datalogix\Guardian\Support\Database\AuthenticatableType;
use Datalogix\Guardian\Support\Database\ForgetsUsers;
use Datalogix\Guardian\Support\Database\HasTable;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The optional alerts each user turned off, kept in the `guardian_alert_preferences` table: one row each.
 */
class AlertPreferences
{
    use ForgetsUsers, HasTable;

    public function table(): string
    {
        return config('guardian-notifications.tables.alert_preferences') ?? 'guardian_alert_preferences';
    }

    /**
     * The values of the events the user turned off.
     *
     * @return array<int, string>
     */
    public function mutedBy(Model $user): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        return $this->forUser($user)->orderBy('event')->pluck('event')->all();
    }

    public function isMutedBy(Model $user, string $event): bool
    {
        return $this->isAvailable() && $this->forUser($user)->where('event', $event)->exists();
    }

    /**
     * Turns off these events, among those the user may turn off, and on the others.
     *
     * @param  array<int, string>  $muted
     * @param  array<int, string>  $optional
     */
    public function save(Model $user, array $muted, array $optional): void
    {
        DB::connection($this->connectionName())->transaction(function () use ($user, $muted, $optional): void {
            $this->forUser($user)->whereIn('event', $optional)->delete();

            $this->query()->insert(array_map(fn (string $event): array => [
                'authenticatable_type' => AuthenticatableType::of($user),
                'authenticatable_id' => UserAttributes::keyOf($user),
                'event' => $event,
                'created_at' => now(),
            ], array_values(array_intersect($muted, $optional))));
        });
    }

    protected function forUser(Model $user): Builder
    {
        return $this->query()
            ->whereIn('authenticatable_type', AuthenticatableType::candidates($user))
            ->where('authenticatable_id', UserAttributes::keyOf($user));
    }
}
