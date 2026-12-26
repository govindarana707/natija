<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'student_id');
    }

    public function rollAllocations(): HasMany
    {
        return $this->hasMany(RollAllocation::class, 'student_id');
    }

    public function examParticipants(): HasMany
    {
        return $this->hasMany(ExamParticipant::class, 'student_id');
    }

    public function resultAccessGrants(): HasMany
    {
        return $this->hasMany(ResultAccessGrant::class, 'student_id');
    }
}
