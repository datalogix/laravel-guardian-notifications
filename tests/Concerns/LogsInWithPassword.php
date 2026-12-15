<?php

namespace Datalogix\GuardianNotifications\Tests\Concerns;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Testing\Fixtures\User;

trait LogsInWithPassword
{
    /**
     * Logs the user in with the password `secret123`, then out.
     */
    protected function logIn(User $user): void
    {
        app(Login::class)(['identifier' => $user->email, 'password' => 'secret123']);
        $this->app['auth']->guard()->logout();
    }
}
