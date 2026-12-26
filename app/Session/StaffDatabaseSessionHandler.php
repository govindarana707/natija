<?php

namespace App\Session;

use Illuminate\Session\DatabaseSessionHandler;

class StaffDatabaseSessionHandler extends DatabaseSessionHandler
{
    protected function addUserInformation(&$payload)
    {
        parent::addUserInformation($payload);
        // Persist the login-time epoch, never silently refresh a revoked session.
        $payload['auth_version'] = ($payload['user_id'] ?? null) !== null
            ? $this->container->make('session')->get('staff_auth_version') : null;

        return $this;
    }
}
