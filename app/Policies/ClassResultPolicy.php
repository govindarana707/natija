<?php

namespace App\Policies;

use App\Authorization\AcademicRecordReads;
use App\Models\AcademicSession;
use App\Models\ExamClass;
use App\Models\User;

class ClassResultPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->role === 'Admin' && AcademicRecordReads::canRead($actor, AcademicSession::class);
    }

    public function process(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function view(User $actor, ExamClass $class): bool
    {
        return $class->exists && $this->viewAny($actor);
    }

    public function publish(User $actor, ExamClass $class): bool
    {
        return $this->view($actor, $class);
    }

    public function verify(User $actor, ExamClass $class): bool
    {
        return $this->view($actor, $class);
    }
}
