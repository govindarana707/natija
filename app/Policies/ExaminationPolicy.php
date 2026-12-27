<?php

namespace App\Policies;

use App\Authorization\AcademicRecordReads;
use App\Authorization\StaffPermissions;
use App\Models\AcademicSession;
use App\Models\Examination;
use App\Models\ExamSubject;
use App\Models\ExamType;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ExaminationPolicy
{
    public function provisionGradingPolicy(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function viewAssigned(User $actor, ExamSubject $subject): bool
    {
        return TeacherAssignment::currentFor($actor)->where('class_offering_id', $subject->class_offering_id)->where('subject_offering_id', $subject->subject_offering_id)->exists();
    }

    public function viewAny(User $actor): bool
    {
        return StaffPermissions::allows($actor, 'access-admin-portal') && AcademicRecordReads::canRead($actor, AcademicSession::class);
    }

    public function view(User $actor, Model $record): bool
    {
        return $record->exists && $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function configure(User $actor, Examination $exam): bool
    {
        return $this->view($actor, $exam) && $exam->status === 'Draft' && $exam->configuration_locked_at === null;
    }

    public function update(User $actor, Model $record): bool
    {
        return $this->view($actor, $record) && $record instanceof ExamType && $record->is_active && ! $record->examinations()->exists();
    }
}
