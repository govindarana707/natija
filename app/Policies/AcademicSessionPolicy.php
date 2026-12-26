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
}
