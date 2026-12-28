<?php

namespace App\Policies;

use App\Authorization\AcademicRecordReads;
use App\Models\AcademicSession;
use App\Models\ResultRun;
use App\Models\User;

class ResultRunPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->role === 'Admin' && AcademicRecordReads::canRead($actor, AcademicSession::class);
    }

    public function process(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function view(User $actor, ResultRun $run): bool
    {
        return $run->exists && $this->viewAny($actor);
    }

    public function publish(User $actor, ResultRun $run): bool
    {
        return $this->view($actor, $run);
    }

    public function verify(User $actor, ResultRun $run): bool
    {
        return $this->view($actor, $run);
    }
}
