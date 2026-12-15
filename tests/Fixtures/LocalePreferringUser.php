<?php

namespace Datalogix\GuardianNotifications\Tests\Fixtures;

use Datalogix\Guardian\Testing\Fixtures\User;
use Illuminate\Contracts\Translation\HasLocalePreference;

class LocalePreferringUser extends User implements HasLocalePreference
{
    public function preferredLocale(): string
    {
        return 'es';
    }
}
