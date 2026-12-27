<?php

namespace App\Models;

use App\Authorization\StaffPermissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeacherAssignment extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['teacher_id', 'class_offering_id', 'cohort_id', 'subject_offering_id', 'starts_at', 'reason'];

    protected function casts(): array
    {
        return [
            'teacher_id' => 'integer', 'class_offering_id' => 'integer', 'cohort_id' => 'integer', 'subject_offering_id' => 'integer',
            'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'active_guard' => 'integer', 'assigned_by' => 'integer',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    public function scopeCurrentFor(Builder $query, ?User $actor): Builder
    {
        if ($actor === null || ! StaffPermissions::allows($actor, 'access-teacher-portal')) {
            return $query->whereRaw('1=0');
        }
        $now = now('UTC')->format('Y-m-d H:i:s.u');

        return $query->whereRaw('CAST(teacher_assignments.status AS BINARY) = ?', ['Active'])->where('teacher_assignments.starts_at', '<=', $now)
            ->where(fn (Builder $dates) => $dates->whereNull('teacher_assignments.ends_at')->orWhere('teacher_assignments.ends_at', '>', $now))
            ->whereHas('teacher', fn (Builder $teacher) => $teacher->where('user_id', $actor->getKey())->whereRaw('CAST(teachers.employment_status AS BINARY) = ?', ['Active'])->whereHas('user', fn (Builder $account) => $account->whereKey($actor->getKey())->whereRaw('CAST(users.role AS BINARY) = ?', ['Teacher'])->whereRaw('CAST(users.status AS BINARY) = ?', ['Active'])->where('must_change_password', 0)->where('auth_version', $actor->auth_version)));
    }

    public function scopeAccessibleTo(Builder $query, ?User $actor, mixed $scope = null): Builder
    {
        if ($actor === null || ! is_array($scope) || ! self::validReadScope($scope)) {
            return $query->whereRaw('1=0');
        }

        return $query->currentFor($actor)->where('teacher_assignments.class_offering_id', $scope['class_offering_id'])
            ->where('teacher_assignments.cohort_id', $scope['cohort_id'])->where('teacher_assignments.subject_offering_id', $scope['subject_offering_id'])
            ->whereHas('classOffering', fn (Builder $offering) => $offering->where('session_id', $scope['session_id']))
            ->whereHas('cohort', function (Builder $cohort) use ($scope): void {
                $cohort->where('class_offering_id', $scope['class_offering_id']);
                $scope['section_id'] === null ? $cohort->whereNull('section_id') : $cohort->where('section_id', $scope['section_id']);
            })
            ->whereHas('subjectOffering', fn (Builder $subject) => $subject->where('class_offering_id', $scope['class_offering_id']));
    }

    private static function validReadScope(array $scope): bool
    {
        $keys = ['session_id', 'class_offering_id', 'cohort_id', 'subject_offering_id', 'section_id'];
        if (count($scope) !== count($keys) || array_diff($keys, array_keys($scope)) !== []) {
            return false;
        }
        foreach ($keys as $key) {
            $value = $scope[$key];
            if ($key === 'section_id' && $value === null) {
                continue;
            }
            if ((! is_int($value) && (! is_string($value) || ! ctype_digit($value)))
                || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                return false;
            }
        }

        return true;
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class);
    }

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    public function subjectOffering(): BelongsTo
    {
        return $this->belongsTo(SubjectOffering::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function createdMarksEntries(): HasMany
    {
        return $this->hasMany(MarksEntry::class, 'created_assignment_id');
    }
}
