<?php

namespace App\Policies;

use App\Authorization\AcademicRecordReads;
use App\Authorization\StaffPermissions;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AcademicStructurePolicy extends AcademicRecordPolicy
{
    public function create(User $actor): bool
    {
        return StaffPermissions::allows($actor, 'access-admin-portal') && AcademicRecordReads::canRead($actor, AcademicSession::class);
    }

    public function update(User $actor, Model $record): bool
    {
        return $this->create($actor) && match (true) {
            $record instanceof Subject => $record->is_active && ! $record->subjectOfferings()->exists(),
            $record instanceof SchoolClass => $record->is_active && ! $record->classOfferings()->exists(),
            $record instanceof Section => $record->is_active && ! $record->cohorts()->exists(),
            default => false,
        };
    }
}
