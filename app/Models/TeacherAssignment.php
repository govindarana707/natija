<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeacherAssignment extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['teacher_id', 'class_offering_id', 'cohort_id', 'subject_offering_id', 'starts_at', 'reason'];

    protected function casts(): array
    {
        return [
            'teacher_id' => 'integer', 'class_offering_id' => 'integer', 'cohort_id' => 'integer', 'subject_offering_id' => 'integer',
            'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'active_guard' => 'integer', 'assigned_by' => 'integer',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class);
    }

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    public function subjectOffering(): BelongsTo
    {
        return $this->belongsTo(SubjectOffering::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function createdMarksEntries(): HasMany
    {
        return $this->hasMany(MarksEntry::class, 'created_assignment_id');
    }
}
