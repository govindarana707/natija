<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicSession extends Model
{
    protected $table = 'academic_sessions';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['label', 'starts_on', 'ends_on'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'active_guard' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function classOfferings(): HasMany
    {
        return $this->hasMany(ClassOffering::class, 'session_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'session_id');
    }

    public function examinations(): HasMany
    {
        return $this->hasMany(Examination::class, 'session_id');
    }
}
