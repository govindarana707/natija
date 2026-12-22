<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamType extends Model
{
    protected $table = 'exam_types';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['name', 'name_normalized'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function examinations(): HasMany
    {
        return $this->hasMany(Examination::class, 'exam_type_id');
    }
}
