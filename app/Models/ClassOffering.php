<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassOffering extends Model
{
    protected $table = 'class_offerings';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['session_id', 'class_id'];

    protected function casts(): array
    {
        return [
            'session_id' => 'integer',
            'progression_policy_id' => 'integer', 'year_end_plan_id' => 'integer', 'lifecycle_configuration_revision' => 'integer',
            'class_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function progressionPolicy(): BelongsTo
    {
        return $this->belongsTo(ProgressionPolicy::class);
    }

    public function yearEndPlan(): BelongsTo
    {
        return $this->belongsTo(YearEndPlan::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'session_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function cohorts(): HasMany
    {
        return $this->hasMany(Cohort::class, 'class_offering_id');
    }

    public function subjectOfferings(): HasMany
    {
        return $this->hasMany(SubjectOffering::class, 'class_offering_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'class_offering_id');
    }

    public function teacherAssignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class, 'class_offering_id');
    }

    public function examClasses(): HasMany
    {
        return $this->hasMany(ExamClass::class, 'class_offering_id');
    }
}
