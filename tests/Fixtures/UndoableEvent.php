<?php

namespace Datalogix\GuardianNotifications\Tests\Fixtures;

use Datalogix\Guardian\Contracts\SecurityEventType;
use Datalogix\Guardian\Enums\Concerns\HasSecurityEventDefaults;

/**
 * A security event a password reset doesn't undo, with an action of its own, like an e-mail change.
 */
enum UndoableEvent: string implements SecurityEventType
{
    use HasSecurityEventDefaults;

    case Changed = 'changed';

    public function describe(array $details = []): string
    {
        return 'Changed';
    }

    public function isSecurityEvent(): bool
    {
        return true;
    }

    public function label(): string
    {
        return 'Changed';
    }

    public function lines(array $details = []): array
    {
        return [];
    }
}
