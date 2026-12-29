<?php

namespace App\Authorization;

use App\Models\AcademicSession;
use App\Models\ClassOffering;
use App\Models\Cohort;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectOffering;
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
        SchoolClass::class => ['admin' => ['id', 'name', 'display_order', 'is_active'], 'teacher' => ['id', 'name']],
        Section::class => ['admin' => ['id', 'name', 'is_active'], 'teacher' => ['id', 'name']],
        Subject::class => ['admin' => ['id', 'code', 'name', 'is_active'], 'teacher' => ['id', 'code', 'name']],
        ClassOffering::class => ['admin' => ['id', 'session_id', 'class_id', 'section_mode', 'status'], 'teacher' => ['id', 'session_id', 'class_id']],
        Cohort::class => ['admin' => ['id', 'class_offering_id', 'section_id', 'status'], 'teacher' => ['id', 'class_offering_id', 'section_id']],
        SubjectOffering::class => ['admin' => ['id', 'class_offering_id', 'subject_id', 'requirement_kind', 'credit_hours', 'is_active'], 'teacher' => ['id', 'class_offering_id', 'subject_id']],
        Student::class => ['admin' => ['id', 'student_code', 'full_name', 'dob', 'gender', 'admission_date', 'guardian_name', 'guardian_contact', 'student_contact', 'address', 'email', 'status'], 'teacher' => []],
        Enrollment::class => ['admin' => ['id', 'student_id', 'session_id', 'class_offering_id', 'cohort_id', 'roll_allocation_id', 'previous_enrollment_id', 'change_kind', 'status', 'starts_on', 'ends_on'], 'teacher' => []],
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
        if ($resource === Teacher::class) {
            return self::query($resource, $actor, $scope)->exists();
        }

        return TeacherAssignment::query()->accessibleTo($actor, $scope)->exists();
    }

    public static function query(string $resource, ?User $actor, mixed $scope = null): Builder
    {
        if (! isset(self::FIELDS[$resource])) {
            throw new AuthorizationException;
        }
        $model = new $resource;
        $fields = self::FIELDS[$resource][$actor?->role === 'Admin' ? 'admin' : 'teacher'];
        $query = $model->newQuery()->select(array_map(fn ($field) => $model->qualifyColumn($resource === Teacher::class && $field === 'email' ? 'profile_email' : $field), $fields ?: ['id']));
        // Restrict serialization as well as SQL projection; eager-loaded relations are not response fields.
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
            return $query->whereRaw('1 = 0');
        }
        if (StaffPermissions::allows($actor, 'access-admin-portal')) {
            return $query->whereExists(self::currentActor($actor, 'Admin')->selectRaw('1')->toBase());
        }
        if (! StaffPermissions::allows($actor, 'access-teacher-portal') || $fields === []) {
            return $query->whereRaw('1 = 0');
        }
        if ($resource === Teacher::class) {
            return $scope === null
                ? $query->where('users.id', $actor->getKey())->whereExists(self::currentActor($actor, 'Teacher')->selectRaw('1')->toBase())
                : $query->whereRaw('1 = 0');
        }
        $assignments = TeacherAssignment::query()->accessibleTo($actor, $scope);
        $offerings = fn () => ClassOffering::query()->whereIn('id', (clone $assignments)->select('teacher_assignments.class_offering_id'));
        $subjects = fn () => SubjectOffering::query()->whereIn('id', (clone $assignments)->select('teacher_assignments.subject_offering_id'));

        return match ($resource) {
            AcademicSession::class => $query->whereIn('academic_sessions.id', $offerings()->select('session_id')),
            SchoolClass::class => $query->whereIn('classes.id', $offerings()->select('class_id')),
            Section::class => $query->whereIn('sections.id', Cohort::query()->whereIn('id', (clone $assignments)->select('teacher_assignments.cohort_id'))->select('section_id')),
            Subject::class => $query->whereIn('subjects.id', $subjects()->select('subject_id')),
            ClassOffering::class => $query->whereIn('class_offerings.id', $assignments->select('teacher_assignments.class_offering_id')),
            Cohort::class => $query->whereIn('cohorts.id', $assignments->select('teacher_assignments.cohort_id')),
            SubjectOffering::class => $query->whereIn('subject_offerings.id', $assignments->select('teacher_assignments.subject_offering_id')),
            default => $query->whereRaw('1 = 0'),
        };
    }

    private static function currentActor(User $actor, string $role): Builder
    {
        return User::query()->whereKey($actor->getKey())
            ->whereRaw('CAST(users.role AS BINARY) = ?', [$role])
            ->whereRaw('CAST(users.status AS BINARY) = ?', ['Active'])
            ->where('must_change_password', 0)->where('auth_version', $actor->auth_version);
    }
}
