<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Section extends Model
{
    protected $table = 'sections';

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

    public function cohorts(): HasMany
    {
        return $this->hasMany(Cohort::class, 'section_id');
    }
}
