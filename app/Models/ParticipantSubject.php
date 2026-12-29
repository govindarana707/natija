<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ParticipantSubject extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'participant_id' => 'integer',
            'exam_class_id' => 'integer',
            'class_id' => 'integer',
            'section_label' => 'string',
            'exam_subject_id' => 'integer',
            'choice_id' => 'integer',
            'is_applicable' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(ExamParticipant::class, 'participant_id');
    }

    public function examClass(): BelongsTo
    {
        return $this->belongsTo(ExamClass::class, 'exam_class_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function examSubject(): BelongsTo
    {
        return $this->belongsTo(ExamSubject::class, 'exam_subject_id');
    }

    public function choice(): BelongsTo
    {
        return $this->belongsTo(EnrollmentSubjectChoice::class, 'choice_id');
    }

    public function marksEntry(): HasOne
    {
        return $this->hasOne(MarksEntry::class, 'participant_subject_id');
    }

    public function submittedMarks(): HasMany
    {
        return $this->hasMany(SubmittedMark::class, 'participant_subject_id');
    }

    public function subjectResults(): HasMany
    {
        return $this->hasMany(SubjectResult::class, 'participant_subject_id');
    }
}
