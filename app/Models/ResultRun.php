<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ResultRun extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'exam_class_id' => 'integer', 'run_no' => 'integer', 'source_revision' => 'integer',
            'configuration_revision' => 'integer', 'roster_revision' => 'integer', 'grading_policy_id' => 'integer',
            'school_snapshot' => 'array', 'policy_snapshot' => 'array', 'input_manifest' => 'array',
            'processed_by' => 'integer', 'processed_at' => 'immutable_datetime', 'rank_ready' => 'boolean',
            'verified_by' => 'integer', 'verified_at' => 'immutable_datetime', 'verified_source_revision' => 'integer',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    public function examClass(): BelongsTo
    {
        return $this->belongsTo(ExamClass::class);
    }

    public function gradingPolicy(): BelongsTo
    {
        return $this->belongsTo(GradingPolicy::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function studentResults(): HasMany
    {
        return $this->hasMany(StudentResult::class, 'result_run_id');
    }

    public function publication(): HasOne
    {
        return $this->hasOne(Publication::class, 'result_run_id');
    }
}
