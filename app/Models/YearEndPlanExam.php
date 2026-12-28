<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class YearEndPlanExam extends Model
{
    public $timestamps = false;

    protected $table = 'year_end_plan_exams';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['year_end_plan_id' => 'integer', 'class_offering_id' => 'integer', 'exam_class_id' => 'integer', 'is_final' => 'boolean'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(YearEndPlan::class, 'year_end_plan_id');
    }

    public function examClass(): BelongsTo
    {
        return $this->belongsTo(ExamClass::class);
    }
}
