<?php

namespace App\Policies;

use App\Authorization\MarksAccess;
use App\Models\Cohort;
use App\Models\ExamSubject;
use App\Models\MarksBatch;
use App\Models\User;

class MarksBatchPolicy
{
    public function enter(User $actor, ExamSubject $subject, Cohort $cohort): bool
    {
        return MarksAccess::allowed($actor, $subject, $cohort);
    }

    public function view(User $actor, MarksBatch $batch): bool
    {
        return $this->enter($actor, $batch->examSubject, $batch->cohort);
    }
}
