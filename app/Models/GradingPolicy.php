<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradingPolicy extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['name', 'policy_contract'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'display_places' => 'integer',
            'policy_contract' => 'array',
            'approved_by' => 'integer',
            'approved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function examClasses(): HasMany
    {
        return $this->hasMany(ExamClass::class, 'grading_policy_id');
    }

    public function bands(): HasMany
    {
        return $this->hasMany(GradingBand::class);
    }

    public function resultRuns(): HasMany
    {
        return $this->hasMany(ResultRun::class, 'grading_policy_id');
    }
}
