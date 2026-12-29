<?php

namespace App\Authorization;

use App\Models\AcademicSession;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AcademicRecordReads
{
    private const PROFILE_FIELDS = ['id', 'teacher_code', 'full_name', 'gender', 'dob', 'phone', 'email', 'address', 'qualification', 'designation', 'joining_date', 'employment_status'];

    public const FIELDS = [
        AcademicSession::class => ['admin' => ['id', 'label', 'starts_on', 'ends_on', 'status'], 'teacher' => ['id', 'label']],
        SchoolClass::class => ['admin' => ['id', 'session_id', 'name', 'display_order', 'section_mode', 'status', 'revision', 'is_final_class', 'progression_exam_class_id'], 'teacher' => ['id', 'session_id', 'name', 'section_mode']],
        Subject::class => ['admin' => ['id', 'code', 'name', 'is_active'], 'teacher' => ['id', 'code', 'name']],
        Student::class => ['admin' => ['id', 'student_code', 'full_name', 'dob', 'gender', 'admission_date', 'guardian_name', 'guardian_contact', 'student_contact', 'address', 'email', 'status'], 'teacher' => []],
        Enrollment::class => ['admin' => ['id', 'student_id', 'session_id', 'class_id', 'section_label', 'roll_number', 'allocation_mode', 'allocated_at', 'previous_enrollment_id', 'change_kind', 'status', 'starts_on', 'ends_on'], 'teacher' => []],
        Teacher::class => ['admin' => self::PROFILE_FIELDS, 'teacher' => self::PROFILE_FIELDS],
    ];

    public static function canRead(User $actor, mixed $resource = null, mixed $scope = null): bool
    {
        if (! is_string($resource) || ! isset(self::FIELDS[$resource])) {
            return false;
        }
        if (StaffPermissions::allows($actor, 'access-admin-portal')) {
            return self::currentActor($actor, 'Admin')->exists();
        }
        if (! StaffPermissions::allows($actor, 'access-teacher-portal') || self::FIELDS[$resource]['teacher'] === []) {
            return false;
        }

        return $resource === Teacher::class ? self::query($resource, $actor, $scope)->exists() : TeacherAssignment::accessibleTo($actor, $scope)->exists();
    }

    public static function query(string $resource, ?User $actor, mixed $scope = null): Builder
    {
        if (! isset(self::FIELDS[$resource])) {
            throw new AuthorizationException;
        }
        $model = new $resource;
        $fields = self::FIELDS[$resource][$actor?->role === 'Admin' ? 'admin' : 'teacher'];
        $query = $model->newQuery()->select(array_map(fn ($field) => $model->qualifyColumn($resource === Teacher::class && $field === 'email' ? 'profile_email' : $field), $fields ?: ['id']));
        $query->afterQuery(function ($records) use ($fields) {
            if (is_iterable($records)) {
                foreach ($records as $record) {
                    if ($record instanceof Model) {
                        $record->setVisible($fields);
                    }
                }
            }

            return $records;
        });
        if ($actor === null) {
            return $query->whereRaw('1=0');
        }
        if (StaffPermissions::allows($actor, 'access-admin-portal')) {
            return $query->whereExists(self::currentActor($actor, 'Admin')->selectRaw('1')->toBase());
        }
        if (! StaffPermissions::allows($actor, 'access-teacher-portal') || $fields === []) {
            return $query->whereRaw('1=0');
        }
        if ($resource === Teacher::class) {
            return $scope === null ? $query->whereKey($actor->id)->whereExists(self::currentActor($actor, 'Teacher')->selectRaw('1')->toBase()) : $query->whereRaw('1=0');
        }
        $assignments = TeacherAssignment::accessibleTo($actor, $scope);

        return match ($resource) {
            AcademicSession::class => $query->whereIn('academic_sessions.id', SchoolClass::whereIn('id', (clone $assignments)->select('class_id'))->select('session_id')),
            SchoolClass::class => $query->whereIn('classes.id', (clone $assignments)->select('class_id')),
            Subject::class => $query->whereIn('subjects.id', (clone $assignments)->select('subject_id')),
            default => $query->whereRaw('1=0'),
        };
    }

    private static function currentActor(User $actor, string $role): Builder
    {
        return User::whereKey($actor->id)->whereRaw('BINARY users.role=?', [$role])->whereRaw('BINARY users.status=?', ['Active'])->where('must_change_password', 0)->where('auth_version', $actor->auth_version);
    }
}
