<?php

namespace App\Policies;

use App\Authorization\AcademicRecordReads;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AcademicRecordPolicy
{
    public function view(User $actor, Model $record, mixed $scope = null): bool
    {
        return $record->getKey() !== null && AcademicRecordReads::query($record::class, $actor, $scope)
            ->whereKey($record->getKey())->exists();
    }
}
