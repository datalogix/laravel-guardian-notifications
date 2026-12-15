<?php

namespace Datalogix\GuardianNotifications\Http\Responses;

use Datalogix\Guardian\Support\Status;
use Illuminate\Contracts\Support\Responsable;
use Symfony\Component\HttpFoundation\Response;

class AlertPreferencesResponse implements Responsable
{
    /**
     * `null` stays on the page, with the status.
     */
    public function toResponse($request): ?Response
    {
        Status::flash('Your alert preferences were saved.', 'success');

        return null;
    }
}
