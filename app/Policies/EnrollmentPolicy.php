<?php

namespace App\Policies;

use App\Authorization\AcademicRecordReads;
use App\Authorization\StaffPermissions;
use App\Models\Enrollment;
use App\Models\User;

class EnrollmentPolicy extends AcademicRecordPolicy
{
    public function create(User $actor): bool
    {
        return StaffPermissions::allows($actor, 'access-admin-portal') && AcademicRecordReads::canRead($actor, Enrollment::class);
    }

    public function activate(User $actor, Enrollment $enrollment): bool
    {
        return $this->create($actor) && $enrollment->status === 'Pending';
    }

    public function withdraw(User $actor, Enrollment $enrollment): bool
    {
        return $this->create($actor) && $enrollment->status === 'Active';
    }
}
