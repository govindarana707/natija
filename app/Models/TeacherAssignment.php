<?php

namespace App\Models;

use App\Authorization\StaffPermissions;
use App\Support\SectionLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class TeacherAssignment extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['teacher_user_id', 'class_id', 'section_label', 'subject_id', 'starts_at', 'reason'];

    protected function casts(): array
    {
        return ['teacher_user_id' => 'integer', 'class_id' => 'integer', 'subject_id' => 'integer', 'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'active_guard' => 'integer', 'assigned_by' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public function scopeCurrentFor(Builder $query, ?User $actor): Builder
    {
        // Marks, exam-subject access and exports always require a real subject.
        return $this->currentResponsibility($query, $actor)->whereNotNull('teacher_assignments.subject_id');
    }

    public function scopeCurrentClassTeacherFor(Builder $query, ?User $actor): Builder
    {
        $today = now('Asia/Kathmandu')->toDateString();

        return $this->currentResponsibility($query, $actor)->whereNull('teacher_assignments.subject_id')
            ->whereHas('schoolClass', fn ($q) => $q->where('status', 'Active')
                ->whereHas('session', fn ($s) => $s->where('status', 'Active')->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)));
    }

    private function currentResponsibility(Builder $query, ?User $actor): Builder
    {
        if ($actor === null || ! StaffPermissions::allows($actor, 'access-teacher-portal')) {
            return $query->whereRaw('1=0');
        }
        $now = now('UTC')->format('Y-m-d H:i:s.u');

        return $query->whereRaw('BINARY teacher_assignments.status=?', ['Active'])->where('teacher_assignments.starts_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('teacher_assignments.ends_at')->orWhere('teacher_assignments.ends_at', '>', $now))
            ->where('teacher_assignments.teacher_user_id', $actor->id)
            ->whereHas('teacher', fn ($q) => $q->whereKey($actor->id)->whereRaw('BINARY users.employment_status=?', ['Active'])->whereRaw('BINARY users.status=?', ['Active'])->where('must_change_password', 0)->where('auth_version', $actor->auth_version));
    }

    public function scopeAccessibleTo(Builder $query, ?User $actor, mixed $scope = null): Builder
    {
        $keys = ['session_id', 'class_id', 'section_label', 'subject_id'];
        if (! is_array($scope) || count($scope) !== 4 || array_diff($keys, array_keys($scope))) {
            return $query->whereRaw('1=0');
        }
        foreach (['session_id', 'class_id', 'subject_id'] as $key) {
            if ((! is_int($scope[$key]) && (! is_string($scope[$key]) || ! ctype_digit($scope[$key]))) || filter_var($scope[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                return $query->whereRaw('1=0');
            }
        }
        try {
            if (! is_string($scope['section_label']) || SectionLabel::normalize($scope['section_label']) !== $scope['section_label']) {
                return $query->whereRaw('1=0');
            }
        } catch (ValidationException) {
            return $query->whereRaw('1=0');
        }

        return $query->currentFor($actor)->where('teacher_assignments.class_id', $scope['class_id'])->where('teacher_assignments.section_label', $scope['section_label'])->where('teacher_assignments.subject_id', $scope['subject_id'])->whereHas('schoolClass', fn ($q) => $q->where('session_id', $scope['session_id']));
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'teacher_user_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function authoredMarks(): HasMany
    {
        return $this->hasMany(Mark::class, 'original_assignment_id');
    }
}
