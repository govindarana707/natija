<?php

namespace App\Policies;

use App\Authorization\AcademicRecordReads;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;

class TeacherAssignmentPolicy
{
    public function create(User $actor): bool
    {
        return $this->listAdministrative($actor);
    }

    public function listAdministrative(User $actor): bool
    {
        return $actor->role === 'Admin' && AcademicRecordReads::canRead($actor, Teacher::class);
    }

    public function viewAny(User $actor, mixed $scope = null): bool
    {
        return TeacherAssignment::query()->accessibleTo($actor, $scope)->exists();
    }

    public function view(User $actor, TeacherAssignment $assignment, mixed $scope = null): bool
    {
        return $assignment->getKey() !== null && TeacherAssignment::query()
            ->accessibleTo($actor, $scope)->whereKey($assignment->getKey())->exists();
    }
}
