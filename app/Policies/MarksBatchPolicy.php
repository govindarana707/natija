<?php

namespace App\Policies;

use App\Authorization\AcademicRecordReads;
use App\Authorization\MarksAccess;
use App\Models\AcademicSession;
use App\Models\ExamSubject;
use App\Models\MarksBatch;
use App\Models\User;

class MarksBatchPolicy
{
    public function review(User $actor): bool
    {
        return $actor->role === 'Admin' && AcademicRecordReads::canRead($actor, AcademicSession::class);
    }

    public function enter(User $actor, ExamSubject $subject, string $sectionLabel): bool
    {
        return MarksAccess::allowed($actor, $subject, $sectionLabel);
    }

    public function view(User $actor, MarksBatch $batch): bool
    {
        return $this->enter($actor, $batch->examSubject, $batch->section_label);
    }
}
