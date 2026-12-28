<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class YearEndPlan extends Model
{
    public $timestamps = false;

    protected $table = 'year_end_plans';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['class_offering_id' => 'integer', 'approved_by' => 'integer', 'approved_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    public function exams(): HasMany
    {
        return $this->hasMany(YearEndPlanExam::class);
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
