<?php

namespace Tests\Feature\Database;

use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicDatabaseTestCase;
use Tests\Support\CombinedTeacherFixtures;

class FoundationTest extends AcademicDatabaseTestCase
{
    public static function invalidRows(): array
    {
        return [
            'singleton' => ['school_profile', ['id' => 2], 'ck_school_profile_singleton'],
            'school revision' => ['school_profile', ['profile_revision' => 0], 'ck_school_profile_revision'],
            'short username' => ['users', ['username' => 'ab'], 'ck_users_username_format'],
            'username namespace' => ['users', ['username' => 'a@b'], 'ck_users_username_format'],
            'username whitespace' => ['users', ['username' => 'ab c'], 'ck_users_username_format'],
            'username uppercase' => ['users', ['username' => 'Admin'], 'ck_users_username_format'],
            'username unicode' => ['users', ['username' => "\u{00E9}cole"], 'ck_users_username_format'],
            'email namespace' => ['users', ['email' => 'invalid'], 'ck_users_email_namespace'],
            'email uppercase' => ['users', ['email' => 'Staff@example.test'], 'ck_users_email_namespace'],
            'email padding' => ['users', ['email' => ' staff@example.test'], 'ck_users_email_namespace'],
            'role' => ['users', ['role' => 'Student'], 'ck_users_role'],
            'account status' => ['users', ['status' => 'Pending'], 'ck_users_status'],
            'password boolean' => ['users', ['must_change_password' => 2], 'ck_users_must_change_password'],
            'auth revision' => ['users', ['auth_version' => 0], 'ck_users_auth_version'],
            'teacher zero' => ['users', ['teacher_code' => 'TCH0000'], 'ck_users_teacher_values'],
            'teacher format' => ['users', ['teacher_code' => 'tch0001'], 'ck_users_teacher_values'],
            'teacher dates' => ['users', ['dob' => '2030-01-01'], 'ck_users_teacher_values'],
            'employment' => ['users', ['employment_status' => 'Unknown'], 'ck_users_teacher_values'],
            'student zero' => ['students', ['student_code' => 'ST000000'], 'ck_students_code'],
            'student format' => ['students', ['student_code' => 'st000001'], 'ck_students_code'],
            'student dates' => ['students', ['dob' => '2030-01-01'], 'ck_students_dates'],
            'student status' => ['students', ['status' => 'Graduated'], 'ck_students_status'],
            'identity revision' => ['students', ['identity_revision' => 0], 'ck_students_revision'],
            'session status' => ['academic_sessions', ['status' => 'Unknown'], 'ck_academic_sessions_status'],
            'session dates' => ['academic_sessions', ['ends_on' => '2025-01-01'], 'ck_academic_sessions_dates'],
            'class boolean' => ['classes', ['revision' => 0], 'ck_classes_revision'],
            'section boolean' => ['classes', ['section_mode' => 'Mixed'], 'ck_classes_mode'],
        ];
    }

    public function test_database_rejects_invalid_rows(): void
    {
        $this->academicSession();
        foreach (self::invalidRows() as [$table, $overrides, $constraint]) {
            try {
                DB::table($table)->insert(array_replace($this->row($table), $overrides));
                $this->fail("Expected {$constraint} rejection.");
            } catch (QueryException $error) {
                $this->assertSame(3819, $error->errorInfo[1]);
                $this->assertStringContainsString($constraint, $error->getMessage());
            }
        }
    }

    public function test_database_rejects_duplicate_identity_keys(): void
    {
        $this->academicSession();
        foreach ([['school_profile', [], 'PRIMARY'], ['users', ['email' => null, 'teacher_code' => 'TCH0002'], 'uq_users_1'],
            ['users', ['username' => 'other', 'teacher_code' => 'TCH0002'], 'uq_users_2'],
            ['users', ['username' => 'other', 'email' => null], 'uq_users_teacher_code'],
            ['students', [], 'uq_students_1'], ['classes', [], 'uq_classes_session_name']] as [$table, $second, $constraint]) {
            DB::beginTransaction();
            try {
                $row = $this->row($table);
                DB::table($table)->insert($row);
                $this->rejected(fn () => DB::table($table)->insert(array_replace($row, $second)), 1062, $constraint);
            } finally {
                DB::rollBack();
            }
        }
        $this->rejected(fn () => $this->academicSession(), 1062, 'uq_academic_sessions_1');
    }

    public function test_one_active_session_and_multiple_planned_sessions(): void
    {
        $first = DB::table('academic_sessions')->insertGetId($this->row('academic_sessions') + ['status' => 'Active']);
        DB::table('academic_sessions')->insert(array_replace($this->row('academic_sessions'), ['label' => '2084']));
        DB::table('academic_sessions')->insert(array_replace($this->row('academic_sessions'), ['label' => '2085']));
        try {
            DB::table('academic_sessions')->where('label', '2084')->update(['status' => 'Active']);
            $this->fail('Two active sessions must be rejected.');
        } catch (QueryException $error) {
            $this->assertSame(1062, $error->errorInfo[1]);
            $this->assertStringContainsString('uq_academic_sessions_2', $error->getMessage());
        }
        DB::transaction(function () use ($first) {
            DB::table('academic_sessions')->where('id', $first)->update(['status' => 'Completed']);
            DB::table('academic_sessions')->where('label', '2084')->update(['status' => 'Active']);
        });
        $this->assertNull(DB::table('academic_sessions')->where('id', $first)->value('active_guard'));
        $this->assertSame(1, DB::table('academic_sessions')->where('label', '2084')->value('active_guard'));
    }

    public function test_models_relationships_casts_microseconds_and_guarded_privileged_fields(): void
    {
        $user = User::forceCreate($this->row('users'));
        $teacher = Teacher::findOrFail($user->id);
        $this->assertTrue($user->teacher->is($teacher));
        $this->assertTrue($teacher->user->is($user));
        $this->assertInstanceOf(CarbonImmutable::class, $teacher->dob);
        $this->assertTrue($user->fresh()->must_change_password);
        $this->assertSame(1, $user->fresh()->auth_version);
        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('remember_token', $user->toArray());
        $this->assertTrue(password_verify('synthetic-password', $user->password));
        $school = SchoolProfile::create($this->row('school_profile'));
        $this->assertSame(1, $school->id);
        $this->assertSame(1, $school->fresh()->profile_revision);
        $student = Student::forceCreate($this->row('students'));
        $this->assertInstanceOf(CarbonImmutable::class, $student->dob);
        $this->assertInstanceOf(CarbonImmutable::class, $student->admission_date);
        $this->assertSame(1, $student->fresh()->identity_revision);
        $session = AcademicSession::create($this->row('academic_sessions'));
        $this->assertInstanceOf(CarbonImmutable::class, $session->starts_on);
        $this->assertNull($session->fresh()->active_guard);
        $class = SchoolClass::create($this->row('classes'));
        $this->assertSame('Active', $class->fresh()->status);
        $this->assertTrue($class->session->is($session));
        $this->assertSame(0, $class->fresh()->display_order);
        $student->created_at = '2026-12-22 01:02:03.123456';
        $student->save();
        $this->assertSame('123456', $student->fresh()->created_at->format('u'));
        foreach ([[$user, ['role', 'status', 'auth_version', 'must_change_password']], [$teacher, ['user_id', 'teacher_code', 'employment_status']], [$student, ['student_code', 'identity_revision', 'status']], [$session, ['status', 'active_guard']]] as [$model, $fields]) {
            foreach ($fields as $field) {
                $this->assertFalse($model->isFillable($field));
            }
        }
        DB::table('users')->insert(['name' => 'Admin', 'password' => 'synthetic', 'role' => 'Admin', 'username' => 'no-email-1', 'email' => null]);
        DB::table('users')->insert(['name' => 'Admin', 'password' => 'synthetic', 'role' => 'Admin', 'username' => 'no-email-2', 'email' => null]);
        $this->assertSame(3, User::count());
        $factoryUser = User::factory()->create();
        $this->assertSame('Admin', $factoryUser->role);
        $this->assertMatchesRegularExpression('/^[!-?A-~]{3,50}$/', $factoryUser->username);
    }

    private function row(string $table): array
    {
        return match ($table) {
            'school_profile' => ['name' => 'Synthetic School', 'address' => 'Test Address', 'phone' => '0000000000', 'principal_name' => 'Synthetic Principal'],
            'users' => ['name' => 'Synthetic Teacher', 'username' => 'teacher.one', 'email' => 'teacher@example.test', 'password' => 'synthetic-password', 'role' => 'Teacher'] + CombinedTeacherFixtures::profile(),
            'students' => ['student_code' => 'ST000001', 'full_name' => 'Synthetic Student', 'dob' => '2010-01-01', 'gender' => 'Test label', 'admission_date' => '2025-01-01', 'guardian_name' => 'Synthetic Guardian', 'guardian_contact' => '0000000000', 'address' => 'Test Address'],
            'academic_sessions' => ['label' => '2083', 'starts_on' => '2026-04-14', 'ends_on' => '2027-04-13'],
            'classes' => ['session_id' => 1, 'name' => 'Class 9', 'name_normalized' => 'class 9'],
        };
    }
}
