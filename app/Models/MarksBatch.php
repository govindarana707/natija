<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarksBatch extends Model
{
    protected $table = 'marks_batches';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'exam_subject_id' => 'integer',
            'exam_class_id' => 'integer',
            'class_offering_id' => 'integer',
            'cohort_id' => 'integer',
            'draft_revision' => 'integer',
            'last_submission_no' => 'integer',
            'current_submission_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function examSubject(): BelongsTo
    {
        return $this->belongsTo(ExamSubject::class, 'exam_subject_id');
    }

    public function examClass(): BelongsTo
    {
        return $this->belongsTo(ExamClass::class, 'exam_class_id');
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class, 'class_offering_id');
    }

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class, 'cohort_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(MarksEntry::class, 'batch_id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(MarksSubmission::class, 'batch_id');
    }

    public function currentSubmission(): BelongsTo
    {
        return $this->belongsTo(MarksSubmission::class, 'current_submission_id');
    }

    public function imports(): HasMany
    {
        return $this->hasMany(MarksImport::class, 'batch_id');
    }
}
