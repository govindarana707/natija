<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamClass extends Model
{
    protected $table = 'exam_classes';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['exam_id', 'session_id', 'class_offering_id', 'grading_policy_id'];

    protected function casts(): array
    {
        return [
            'exam_id' => 'integer',
            'session_id' => 'integer',
            'class_offering_id' => 'integer',
            'grading_policy_id' => 'integer',
            'configuration_revision' => 'integer',
            'roster_revision' => 'integer',
            'source_revision' => 'integer',
            'roster_confirmed_by' => 'integer',
            'last_run_number' => 'integer',
            'current_publication_id' => 'integer',
            'grant_epoch' => 'integer',
            'roster_confirmed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function examination(): BelongsTo
    {
        return $this->belongsTo(Examination::class, 'exam_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'session_id');
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class, 'class_offering_id');
    }

    public function gradingPolicy(): BelongsTo
    {
        return $this->belongsTo(GradingPolicy::class, 'grading_policy_id');
    }

    public function rosterConfirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'roster_confirmed_by');
    }

    public function examSubjects(): HasMany
    {
        return $this->hasMany(ExamSubject::class, 'exam_class_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ExamParticipant::class, 'exam_class_id');
    }

    public function marksBatches(): HasMany
    {
        return $this->hasMany(MarksBatch::class, 'exam_class_id');
    }

    public function resultRuns(): HasMany
    {
        return $this->hasMany(ResultRun::class, 'exam_class_id');
    }

    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class, 'exam_class_id');
    }

    public function currentPublication(): BelongsTo
    {
        return $this->belongsTo(Publication::class, 'current_publication_id');
    }
}
