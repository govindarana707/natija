<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubjectOffering extends Model
{
    protected $table = 'subject_offerings';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['class_offering_id', 'subject_id', 'requirement_kind', 'credit_hours'];

    protected function casts(): array
    {
        return [
            'class_offering_id' => 'integer',
            'subject_id' => 'integer',
            'credit_hours' => 'decimal:2',
            'is_active' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class, 'class_offering_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function enrollmentSubjectChoices(): HasMany
    {
        return $this->hasMany(EnrollmentSubjectChoice::class, 'subject_offering_id');
    }

    public function teacherAssignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class, 'subject_offering_id');
    }

    public function examSubjects(): HasMany
    {
        return $this->hasMany(ExamSubject::class, 'subject_offering_id');
    }
}
