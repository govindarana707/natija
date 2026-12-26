<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentResult extends Model
{
    protected $table = 'student_results';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected $hidden = ['comparability_signature'];

    protected function casts(): array
    {
        return [
            'result_run_id' => 'integer',
            'exam_class_id' => 'integer',
            'participant_id' => 'integer',
            'rank_number' => 'integer',
            'applicable_max_total' => 'decimal:2',
            'obtained_total' => 'decimal:2',
            'percentage_display' => 'decimal:2',
            'credit_sum' => 'decimal:2',
            'gpa_display' => 'decimal:2',
            'weighted_grade_sum' => 'decimal:4',
            'identity_snapshot' => 'array',
            'comparability_snapshot' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function resultRun(): BelongsTo
    {
        return $this->belongsTo(ResultRun::class, 'result_run_id');
    }

    public function examClass(): BelongsTo
    {
        return $this->belongsTo(ExamClass::class, 'exam_class_id');
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(ExamParticipant::class, 'participant_id');
    }

    public function subjectResults(): HasMany
    {
        return $this->hasMany(SubjectResult::class, 'student_result_id');
    }

    public function lookupKeys(): HasMany
    {
        return $this->hasMany(ResultLookupKey::class, 'student_result_id');
    }

    public function accessGrants(): HasMany
    {
        return $this->hasMany(ResultAccessGrant::class, 'student_result_id');
    }
}
