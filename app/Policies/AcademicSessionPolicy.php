<?php

namespace App\Policies;

use App\Authorization\AcademicRecordReads;
use App\Authorization\StaffPermissions;
use App\Models\AcademicSession;
use App\Models\User;

class AcademicSessionPolicy extends AcademicRecordPolicy
{
    public function create(User $actor): bool
    {
        return StaffPermissions::allows($actor, 'access-admin-portal')
            && AcademicRecordReads::canRead($actor, AcademicSession::class);
    }

    public function update(User $actor, AcademicSession $session): bool
    {
        return $this->create($actor) && $session->status === 'Planned';
    }

    public function activate(User $actor, AcademicSession $session): bool
    {
        return $this->update($actor, $session);
    }

    public function close(User $actor, AcademicSession $session): bool
    {
        // Every approved downstream readiness condition must be enforced before enabling closure.
        return false;
    }
}
