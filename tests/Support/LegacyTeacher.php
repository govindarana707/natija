<?php

namespace Tests\Support;

use Illuminate\Database\Eloquent\Model;

/** Used only to verify the original, deliberately unmigrated SQL schema. */
class LegacyTeacher extends Model
{
    protected $table = 'teachers';

    public function teacherAssignments()
    {
        return $this->hasMany(LegacyTeacherAssignment::class, 'teacher_id');
    }
}
