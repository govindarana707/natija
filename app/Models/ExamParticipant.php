<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ExamParticipant extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'exam_class_id' => 'integer',
            'class_offering_id' => 'integer',
            'enrollment_id' => 'integer',
            'cohort_id' => 'integer',
            'roster_revision' => 'integer',
            'recorded_by' => 'integer',
            'optional_zero_confirmed_by' => 'integer',
            'optional_zero_confirmed_at' => 'immutable_datetime',
            'exam_id' => 'integer',
            'student_id' => 'integer',
            'identity_snapshot' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function optionalZeroConfirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'optional_zero_confirmed_by');
    }

    public function examClass(): BelongsTo
    {
        return $this->belongsTo(ExamClass::class, 'exam_class_id');
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class, 'class_offering_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'enrollment_id');
    }

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class, 'cohort_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function examination(): BelongsTo
    {
        return $this->belongsTo(Examination::class, 'exam_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function symbols(): HasMany
    {
        return $this->hasMany(ParticipantSymbol::class, 'participant_id');
    }

    public function participantSubjects(): HasMany
    {
        return $this->hasMany(ParticipantSubject::class, 'participant_id');
    }

    public function currentSymbol(): HasOne
    {
        return $this->hasOne(ParticipantSymbol::class, 'participant_id')->where('is_current', true);
    }

    public function studentResults(): HasMany
    {
        return $this->hasMany(StudentResult::class, 'participant_id');
    }
}
