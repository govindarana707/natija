<?php

namespace App\Policies;

use App\Authorization\AcademicRecordReads;
use App\Authorization\StaffPermissions;
use App\Models\Teacher;
use App\Models\User;

class TeacherPolicy extends AcademicRecordPolicy
{
    public function viewAssignments(User $actor, Teacher $teacher): bool
    {
        return StaffPermissions::allows($actor, 'access-admin-portal') && $teacher->getKey() !== null && AcademicRecordReads::query(Teacher::class, $actor)->whereKey($teacher->id)->exists();
    }

    public function create(User $actor): bool
    {
        return StaffPermissions::allows($actor, 'access-admin-portal') && AcademicRecordReads::canRead($actor, Teacher::class);
    }
}
