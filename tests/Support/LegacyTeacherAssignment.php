<?php

namespace Tests\Support;

use App\Models\TeacherAssignment;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LegacyTeacherAssignment extends TeacherAssignment
{
    protected function casts(): array
    {
        return parent::casts() + ['teacher_id' => 'integer'];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(LegacyTeacher::class, 'teacher_id');
    }
}
