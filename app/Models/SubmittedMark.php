<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubmittedMark extends Model
{
    protected $table = 'submitted_marks';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'submission_id' => 'integer',
            'batch_id' => 'integer',
            'marks_entry_id' => 'integer',
            'participant_subject_id' => 'integer',
            'author_id' => 'integer',
            'last_editor_id' => 'integer',
            'theory_mark' => 'decimal:2',
            'practical_mark' => 'decimal:2',
            'theory_absent' => 'boolean',
            'practical_absent' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(MarksSubmission::class, 'submission_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MarksBatch::class, 'batch_id');
    }

    public function marksEntry(): BelongsTo
    {
        return $this->belongsTo(MarksEntry::class, 'marks_entry_id');
    }

    public function participantSubject(): BelongsTo
    {
        return $this->belongsTo(ParticipantSubject::class, 'participant_subject_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function lastEditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_editor_id');
    }

    public function subjectResults(): HasMany
    {
        return $this->hasMany(SubjectResult::class, 'submitted_mark_id');
    }
}
