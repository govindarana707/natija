<?php

namespace App\Policies;

use App\Models\TeacherAssignment;
use App\Models\User;

class TeacherAssignmentPolicy
{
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
