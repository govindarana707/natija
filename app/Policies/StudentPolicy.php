<?php

namespace App\Policies;

use App\Authorization\AcademicRecordReads;
use App\Authorization\StaffPermissions;
use App\Models\Student;
use App\Models\User;

class StudentPolicy extends AcademicRecordPolicy
{
    public function create(User $actor): bool
    {
        return StaffPermissions::allows($actor, 'access-admin-portal') && AcademicRecordReads::canRead($actor, Student::class);
    }

    public function correct(User $actor, Student $student): bool
    {
        return $student->exists && $this->create($actor);
    }
}
