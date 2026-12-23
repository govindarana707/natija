<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cohort extends Model
{
    protected $table = 'cohorts';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['class_offering_id', 'section_id'];

    protected function casts(): array
    {
        return [
            'class_offering_id' => 'integer',
            'section_id' => 'integer',
            'section_key' => 'integer',
            'active_offering_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class, 'class_offering_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'section_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'cohort_id');
    }

    public function rollAllocations(): HasMany
    {
        return $this->hasMany(RollAllocation::class, 'cohort_id');
    }

    public function teacherAssignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class, 'cohort_id');
    }

    public function examParticipants(): HasMany
    {
        return $this->hasMany(ExamParticipant::class, 'cohort_id');
    }

    public function marksBatches(): HasMany
    {
        return $this->hasMany(MarksBatch::class, 'cohort_id');
    }
}
