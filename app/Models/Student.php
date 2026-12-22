<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Student extends Model
{
    protected $table = 'students';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['full_name', 'dob', 'gender', 'admission_date', 'guardian_name', 'guardian_contact', 'student_contact', 'address', 'email', 'photo_path'];

    protected function casts(): array
    {
        return [
            'dob' => 'immutable_date',
            'admission_date' => 'immutable_date',
            'identity_revision' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
