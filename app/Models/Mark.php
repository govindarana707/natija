<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Mark extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'participant_id' => 'integer', 'exam_subject_id' => 'integer', 'exam_class_id' => 'integer', 'class_id' => 'integer',
            'revision' => 'integer', 'theory_mark' => 'decimal:2', 'practical_mark' => 'decimal:2',
            'theory_absent' => 'boolean', 'practical_absent' => 'boolean',
            'author_id' => 'integer', 'original_assignment_id' => 'integer', 'last_editor_id' => 'integer',
            'submitted_by' => 'integer', 'submitted_at' => 'immutable_datetime',
            'reviewed_by' => 'integer', 'reviewed_at' => 'immutable_datetime',
            'correction_authorized_by' => 'integer', 'correction_authorized_at' => 'immutable_datetime',
        ];
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(ExamParticipant::class, 'participant_id');
    }

    public function examClass(): BelongsTo
    {
        return $this->belongsTo(ExamClass::class);
    }

    public function examSubject(): BelongsTo
    {
        return $this->belongsTo(ExamSubject::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function originalAssignment(): BelongsTo
    {
        return $this->belongsTo(TeacherAssignment::class, 'original_assignment_id');
    }
}
