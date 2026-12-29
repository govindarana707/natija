<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolClass extends Model
{
    protected $table = 'classes';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['session_id', 'name', 'name_normalized', 'display_order', 'section_mode'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'session_id' => 'integer', 'display_order' => 'integer', 'is_final_class' => 'boolean', 'progression_exam_class_id' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'session_id');
    }

    public function progressionExamClass(): BelongsTo
    {
        return $this->belongsTo(ExamClass::class, 'progression_exam_class_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'class_id');
    }

    public function rollAllocations(): HasMany
    {
        return $this->hasMany(RollAllocation::class, 'class_id');
    }

    public function teacherAssignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class, 'class_id');
    }

    public function examClasses(): HasMany
    {
        return $this->hasMany(ExamClass::class, 'class_id');
    }

    public function isUsed(): bool
    {
        return $this->enrollments()->exists() || $this->teacherAssignments()->exists() || $this->examClasses()->exists() || $this->rollAllocations()->exists();
    }
}
