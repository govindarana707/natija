<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolProfile extends Model
{
    protected $table = 'school_profile';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    public $incrementing = false;

    protected $attributes = ['id' => 1];

    protected $fillable = ['name', 'address', 'phone', 'email', 'principal_name', 'logo_path'];

    protected function casts(): array
    {
        return [
            'profile_revision' => 'integer',
            'next_symbol' => 'integer',
            'next_student' => 'integer',
            'next_teacher' => 'integer',
            'next_exam' => 'integer',
            'lookup_maintenance' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
