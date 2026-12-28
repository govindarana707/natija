<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassProgressionRule extends Model
{
    public $timestamps = false;

    protected $table = 'class_progression_rules';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['progression_policy_id' => 'integer', 'class_id' => 'integer', 'next_class_id' => 'integer', 'is_final_class' => 'boolean'];
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(ProgressionPolicy::class, 'progression_policy_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function nextClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'next_class_id');
    }
}
