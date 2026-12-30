<?php

namespace App\Policies;

use App\Authorization\AcademicRecordReads;
use App\Authorization\MarksAccess;
use App\Models\AcademicSession;
use App\Models\ExamSubject;
use App\Models\Mark;
use App\Models\User;

class MarkPolicy
{
    public function review(User $actor): bool
    {
        return $actor->role === 'Admin' && AcademicRecordReads::canRead($actor, AcademicSession::class);
    }

    public function enter(User $actor, ExamSubject $subject, string $sectionLabel): bool
    {
        return MarksAccess::allowed($actor, $subject, $sectionLabel);
    }

    public function view(User $actor, Mark $mark): bool
    {
        return $this->enter($actor, $mark->examSubject, $mark->section_label);
    }
}
