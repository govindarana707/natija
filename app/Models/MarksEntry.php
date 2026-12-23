<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarksEntry extends Model
{
    protected $table = 'marks_entries';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'batch_id' => 'integer',
            'participant_subject_id' => 'integer',
            'exam_subject_id' => 'integer',
            'cohort_id' => 'integer',
            'created_by' => 'integer',
            'created_assignment_id' => 'integer',
            'last_modified_by' => 'integer',
            'revision' => 'integer',
            'theory_mark' => 'decimal:2',
            'practical_mark' => 'decimal:2',
            'theory_absent' => 'boolean',
            'practical_absent' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MarksBatch::class, 'batch_id');
    }

    public function participantSubject(): BelongsTo
    {
        return $this->belongsTo(ParticipantSubject::class, 'participant_subject_id');
    }

    public function examSubject(): BelongsTo
    {
        return $this->belongsTo(ExamSubject::class, 'exam_subject_id');
    }

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class, 'cohort_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function createdAssignment(): BelongsTo
    {
        return $this->belongsTo(TeacherAssignment::class, 'created_assignment_id');
    }

    public function lastModifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_modified_by');
    }

    public function submittedMarks(): HasMany
    {
        return $this->hasMany(SubmittedMark::class, 'marks_entry_id');
    }
}
