<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradingBand extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'grading_policy_id' => 'integer', 'lower_percent' => 'decimal:2', 'upper_percent' => 'decimal:2',
            'upper_inclusive' => 'boolean', 'grade_point' => 'decimal:2', 'is_ng' => 'boolean',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    public function gradingPolicy(): BelongsTo
    {
        return $this->belongsTo(GradingPolicy::class);
    }

    public function subjectResults(): HasMany
    {
        return $this->hasMany(SubjectResult::class, 'threshold_band_id');
    }
}
