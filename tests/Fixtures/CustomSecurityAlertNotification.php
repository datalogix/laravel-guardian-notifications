<?php

namespace Datalogix\GuardianNotifications\Tests\Fixtures;

use Datalogix\GuardianNotifications\Notifications\SecurityAlertNotification;

class CustomSecurityAlertNotification extends SecurityAlertNotification
{
    protected function subject(): string
    {
        return '[Acme] '.parent::subject();
    }
}
