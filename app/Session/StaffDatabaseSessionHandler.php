<?php

namespace App\Session;

use App\Services\Results\SessionGrants;
use Illuminate\Session\DatabaseSessionHandler;

class StaffDatabaseSessionHandler extends DatabaseSessionHandler
{
    private ?string $loadedId = null;

    public function read($sessionId): string|false
    {
        $this->loadedId = $sessionId;

        return parent::read($sessionId);
    }

    public function setExists($value)
    {
        // Laravel calls this on migration even when it keeps the old session row.
        if (! $value && $this->loadedId !== null) {
            $this->getQuery()->where('id', $this->loadedId)->whereNotNull('grant_result_id')
                ->update(SessionGrants::EMPTY_FIELDS);
            $this->loadedId = null;
        }

        return parent::setExists($value);
    }

    protected function addUserInformation(&$payload)
    {
        parent::addUserInformation($payload);
        // Persist the login-time epoch, never silently refresh a revoked session.
        $payload['auth_version'] = ($payload['user_id'] ?? null) !== null
            ? $this->container->make('session')->get('staff_auth_version') : null;

        return $this;
    }
}
