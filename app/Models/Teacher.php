<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Teacher extends Model
{
    public const CREATED_AT = 'teacher_created_at';

    public const UPDATED_AT = 'teacher_updated_at';

    // A role-scoped profile projection of the account, not a second identity store.
    protected $table = 'users';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['full_name', 'gender', 'dob', 'phone', 'email', 'address', 'qualification', 'designation', 'joining_date', 'photo_path'];

    protected $hidden = ['password', 'remember_token', 'username', 'name', 'profile_email', 'auth_version', 'temporary_password_expires_at', 'role', 'status', 'must_change_password', 'email_verified_at', 'password_changed_at', 'disabled_at', 'legacy_teacher_id', 'teacher_created_at', 'teacher_updated_at'];

    protected $appends = ['email'];

    protected static function booted(): void
    {
        static::addGlobalScope('teacher', fn (Builder $query) => $query->whereRaw('CAST('.$query->qualifyColumn('role').' AS BINARY) = ?', ['Teacher'])->whereNotNull($query->qualifyColumn('teacher_code')));
    }

    public function getEmailAttribute(): ?string
    {
        return $this->attributes['profile_email'] ?? null;
    }

    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['profile_email'] = $value;
    }

    public function getUserIdAttribute(): ?int
    {
        return $this->getKey();
    }

    public function getCreatedAtAttribute(): ?CarbonImmutable
    {
        return $this->getAttribute('teacher_created_at');
    }

    public function getUpdatedAtAttribute(): ?CarbonImmutable
    {
        return $this->getAttribute('teacher_updated_at');
    }

    public function getRouteKeyName(): string
    {
        return 'teacher_code';
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'dob' => 'immutable_date',
            'joining_date' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'teacher_created_at' => 'immutable_datetime',
            'teacher_updated_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id', 'id');
    }

    public function teacherAssignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class, 'teacher_user_id');
    }
}
