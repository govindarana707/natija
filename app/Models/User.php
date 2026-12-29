<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'legacy_teacher_id', 'teacher_code', 'full_name', 'gender', 'dob', 'phone', 'profile_email',
        'address', 'qualification', 'designation', 'joining_date', 'photo_path', 'employment_status',
        'teacher_created_at', 'teacher_updated_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'temporary_password_expires_at' => 'immutable_datetime',
            'auth_version' => 'integer',
            'password_changed_at' => 'immutable_datetime',
            'disabled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'dob' => 'immutable_date',
            'joining_date' => 'immutable_date',
            'teacher_created_at' => 'immutable_datetime',
            'teacher_updated_at' => 'immutable_datetime',
        ];
    }

    public function temporaryPasswordIsExpired(): bool
    {
        return $this->must_change_password && ($this->temporary_password_expires_at === null
            || $this->temporary_password_expires_at->lessThanOrEqualTo(now()));
    }

    public function teacher(): HasOne
    {
        return $this->hasOne(Teacher::class, 'id', 'id');
    }
}
