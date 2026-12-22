<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Enrollment extends Model
{
    protected $table = 'enrollments';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['student_id', 'session_id', 'class_offering_id', 'cohort_id', 'previous_enrollment_id', 'change_kind', 'starts_on', 'change_reason'];

    protected function casts(): array
    {
        return [
            'student_id' => 'integer',
            'session_id' => 'integer',
            'class_offering_id' => 'integer',
            'cohort_id' => 'integer',
            'roll_allocation_id' => 'integer',
            'previous_enrollment_id' => 'integer',
            'active_student_id' => 'integer',
            'confirmed_by' => 'integer',
            'revision' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'confirmed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'session_id');
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class, 'class_offering_id');
    }

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class, 'cohort_id');
    }

    public function rollAllocation(): BelongsTo
    {
        return $this->belongsTo(RollAllocation::class, 'roll_allocation_id');
    }

    public function previousEnrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'previous_enrollment_id');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function nextEnrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'previous_enrollment_id');
    }

    public function subjectChoices(): HasMany
    {
        return $this->hasMany(EnrollmentSubjectChoice::class, 'enrollment_id');
    }

    public function examParticipants(): HasMany
    {
        return $this->hasMany(ExamParticipant::class, 'enrollment_id');
    }
}
