<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Teacher extends Model
{
    protected $table = 'teachers';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['full_name', 'gender', 'dob', 'phone', 'email', 'address', 'qualification', 'designation', 'joining_date', 'photo_path'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'dob' => 'immutable_date',
            'joining_date' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
