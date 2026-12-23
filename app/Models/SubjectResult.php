<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubjectResult extends Model
{
    protected $table = 'subject_results';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'student_result_id' => 'integer',
            'participant_id' => 'integer',
            'participant_subject_id' => 'integer',
            'submitted_mark_id' => 'integer',
            'threshold_band_id' => 'integer',
            'subject_obtained' => 'decimal:2',
            'subject_max' => 'decimal:2',
            'grade_point' => 'decimal:2',
            'component_passed' => 'boolean',
            'configuration_snapshot' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function studentResult(): BelongsTo
    {
        return $this->belongsTo(StudentResult::class, 'student_result_id');
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(ExamParticipant::class, 'participant_id');
    }

    public function participantSubject(): BelongsTo
    {
        return $this->belongsTo(ParticipantSubject::class, 'participant_subject_id');
    }

    public function submittedMark(): BelongsTo
    {
        return $this->belongsTo(SubmittedMark::class, 'submitted_mark_id');
    }

    public function thresholdBand(): BelongsTo
    {
        return $this->belongsTo(GradingBand::class, 'threshold_band_id');
    }
}
