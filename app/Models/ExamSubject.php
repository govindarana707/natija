<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ExamSubject extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['exam_class_id', 'class_offering_id', 'subject_offering_id', 'code_snapshot', 'name_snapshot', 'requirement_kind', 'credit_hours', 'theory_max', 'theory_pass', 'practical_max', 'practical_pass'];

    protected function casts(): array
    {
        return [
            'exam_class_id' => 'integer', 'class_offering_id' => 'integer', 'subject_offering_id' => 'integer', 'revision' => 'integer',
            'credit_hours' => 'decimal:2', 'theory_max' => 'decimal:2', 'theory_pass' => 'decimal:2', 'practical_max' => 'decimal:2', 'practical_pass' => 'decimal:2', 'full_marks' => 'decimal:2',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    public function examClass(): BelongsTo
    {
        return $this->belongsTo(ExamClass::class);
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class);
    }

    public function subjectOffering(): BelongsTo
    {
        return $this->belongsTo(SubjectOffering::class);
    }

    public function schedule(): HasOne
    {
        return $this->hasOne(ExamSchedule::class);
    }

    public function participantSubjects(): HasMany
    {
        return $this->hasMany(ParticipantSubject::class, 'exam_subject_id');
    }

    public function marksBatches(): HasMany
    {
        return $this->hasMany(MarksBatch::class, 'exam_subject_id');
    }
}
