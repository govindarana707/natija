<?php

namespace Tests\Feature\Auth;

use App\Authorization\AcademicRecordReads;
use App\Http\Middleware\EnsureStaffRole;
use App\Http\Middleware\EnsureStaffSession;
use App\Models\AcademicSession;
use App\Models\ClassOffering;
use App\Models\Cohort;
use App\Models\Enrollment;
use App\Models\ExamSubject;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\Support\CombinedStaffLifecycleTestCase;
use Tests\Support\CombinedTeacherFixtures;

class AcademicRecordAuthorizationTest extends CombinedStaffLifecycleTestCase
{
    private User $admin;

    private User $owner;

    private User $other;

    private Teacher $profile;

    private Teacher $otherProfile;

    private TeacherAssignment $assignment;

    private array $scope;

    private array $foreignScope;

    private array $records;

    private array $foreignRecords;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_000200_create_academic_scopes_and_curriculum.php',
            '2026_12_22_000300_create_rolls_and_enrollments.php',
            '2026_12_22_000400_create_teacher_assignments_and_sequences.php'] as $file) {
            $this->migrateFile($file);
        }
        $this->freezeTime();
        $this->admin = $this->account();
        $this->owner = $this->account(['username' => 'record.owner', 'email' => null, 'role' => 'Teacher']);
        $this->other = $this->account(['username' => 'record.other', 'email' => null, 'role' => 'Teacher']);
        $this->profile = $this->profile($this->owner, 'TCH0001');
        $this->otherProfile = $this->profile($this->other, 'TCH0002');
        $session = $this->academicSession();
        $otherSession = $this->academicSession('2084');
        $class = DB::table('classes')->insertGetId(['name' => 'Class 9', 'name_normalized' => 'class 9']);
        $offering = DB::table('class_offerings')->insertGetId(['session_id' => $session, 'class_id' => $class, 'section_mode' => 'Sectioned']);
        $section = DB::table('sections')->insertGetId(['name' => 'A', 'name_normalized' => 'a']);
        $cohort = DB::table('cohorts')->insertGetId(['class_offering_id' => $offering, 'section_id' => $section]);
        $subject = $this->subjectOffering($offering, 'MATH-9', 'Compulsory');
        $this->scope = ['session_id' => $session, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'subject_offering_id' => $subject, 'section_id' => $section];
        [$foreignOffering, $foreignCohort, $foreignClass] = $this->scope($otherSession, 'Class 10');
        $foreignSubject = $this->subjectOffering($foreignOffering, 'SCI-10', 'Compulsory');
        $this->foreignScope = ['session_id' => $otherSession, 'class_offering_id' => $foreignOffering, 'cohort_id' => $foreignCohort, 'subject_offering_id' => $foreignSubject, 'section_id' => null];
        $this->assignment = $this->assign($this->profile, $this->scope);
        $this->assign($this->otherProfile, $this->foreignScope);
        $student = $this->student('ST000001');
        $otherStudent = $this->student('ST000002');
        DB::table('students')->where('id', $student)->update(['photo_path' => 'private/student-photo.png', 'guardian_contact' => 'PRIVATE-GUARDIAN-CONTACT']);
        $enrollment = DB::table('enrollments')->insertGetId($this->enrollmentRow($session, $offering, $cohort, $student, $this->admin->id));
        $otherEnrollment = DB::table('enrollments')->insertGetId($this->enrollmentRow($otherSession, $foreignOffering, $foreignCohort, $otherStudent, $this->admin->id));
        $this->records = [AcademicSession::class => AcademicSession::findOrFail($session), SchoolClass::class => SchoolClass::findOrFail($class),
            Section::class => Section::findOrFail($section), ClassOffering::class => ClassOffering::findOrFail($offering), Cohort::class => Cohort::findOrFail($cohort),
            SubjectOffering::class => SubjectOffering::findOrFail($subject), Subject::class => SubjectOffering::findOrFail($subject)->subject,
            Student::class => Student::findOrFail($student), Enrollment::class => Enrollment::findOrFail($enrollment), Teacher::class => $this->profile];
        $this->foreignRecords = [AcademicSession::class => AcademicSession::findOrFail($otherSession), SchoolClass::class => SchoolClass::findOrFail($foreignClass),
            ClassOffering::class => ClassOffering::findOrFail($foreignOffering), Cohort::class => Cohort::findOrFail($foreignCohort),
            SubjectOffering::class => SubjectOffering::findOrFail($foreignSubject), Subject::class => SubjectOffering::findOrFail($foreignSubject)->subject,
            Student::class => Student::findOrFail($otherStudent), Enrollment::class => Enrollment::findOrFail($otherEnrollment), Teacher::class => $this->otherProfile];
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function profile(User $user, string $code): Teacher
    {
        return CombinedTeacherFixtures::create(['user_id' => $user->id, 'teacher_code' => $code, 'full_name' => 'Synthetic Teacher', 'gender' => 'Test label',
            'dob' => '1990-01-01', 'phone' => '0000000000', 'email' => 'official@example.test', 'address' => 'Private synthetic address',
            'qualification' => 'Test qualification', 'designation' => 'Test teacher', 'joining_date' => '2025-01-01', 'photo_path' => 'private/teacher-photo.png']);
    }

    private function assign(Teacher $teacher, array $scope): TeacherAssignment
    {
        return TeacherAssignment::forceCreate(['teacher_user_id' => $teacher->id, 'class_offering_id' => $scope['class_offering_id'], 'cohort_id' => $scope['cohort_id'],
            'subject_offering_id' => $scope['subject_offering_id'], 'starts_at' => now()->subHour(), 'status' => 'Active', 'reason' => 'Synthetic assignment', 'assigned_by' => $this->admin->id]);
    }

    private function academicFields(): array
    {
        return [AcademicSession::class => ['id', 'label'], SchoolClass::class => ['id', 'name'], Section::class => ['id', 'name'],
            Subject::class => ['id', 'code', 'name'], ClassOffering::class => ['id', 'session_id', 'class_id'],
            Cohort::class => ['id', 'class_offering_id', 'section_id'], SubjectOffering::class => ['id', 'class_offering_id', 'subject_id']];
    }

    public function test_admin_has_explicit_reads_and_only_approved_session_creation_without_global_bypass(): void
    {
        foreach ($this->records as $resource => $record) {
            $this->assertTrue(Gate::forUser($this->admin)->allows('read-academic-records', [$resource]));
            $this->assertTrue(Gate::forUser($this->admin)->allows('view', [$record]));
            $this->assertNotNull(AcademicRecordReads::query($resource, $this->admin)->find($record->getKey()));
            foreach (['create', 'update', 'delete', 'forceDelete', 'restore'] as $ability) {
                $this->assertSame(($resource === AcademicSession::class && in_array($ability, ['create', 'update'], true)) || (in_array($resource, [SchoolClass::class, Section::class, Subject::class, SubjectOffering::class, Student::class, Enrollment::class, Teacher::class, ClassOffering::class, Cohort::class], true) && $ability === 'create'), Gate::forUser($this->admin)->allows($ability, $record));
                $this->assertFalse(Gate::forUser($this->owner)->allows($ability, $record));
            }
        }
        $student = AcademicRecordReads::query(Student::class, $this->admin)->findOrFail($this->records[Student::class]->id)->toArray();
        $this->assertArrayHasKey('dob', $student);
        $this->assertSame('PRIVATE-GUARDIAN-CONTACT', $student['guardian_contact']);
        $this->assertArrayNotHasKey('photo_path', $student);
        $this->assertArrayNotHasKey('identity_revision', $student);
        $this->assertFalse(Gate::forUser($this->admin)->allows('read-academic-records', [ExamSubject::class]));
        $this->assertFalse(Gate::forUser($this->admin)->allows('read-academic-records'));
        $this->assertFalse(Gate::forUser($this->admin)->allows('read-academic-records', [['invalid']]));
        $this->assertTrue(Gate::forUser($this->admin)->allows('create', User::class));
        try {
            AcademicRecordReads::query(ExamSubject::class, $this->admin);
            $this->fail('Unapproved model was readable.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    public function test_teacher_academic_reads_are_assignment_scoped_and_field_projected(): void
    {
        foreach ($this->academicFields() as $resource => $fields) {
            $record = $this->records[$resource];
            $this->assertTrue(Gate::forUser($this->owner)->allows('read-academic-records', [$resource, $this->scope]));
            $this->assertTrue(Gate::forUser($this->owner)->allows('view', [$record, $this->scope]));
            $rows = AcademicRecordReads::query($resource, $this->owner, $this->scope)->get();
            $this->assertSame([$record->id], $rows->pluck('id')->all());
            $this->assertSame($fields, array_keys($rows->first()->toArray()));
            $this->assertFalse(Gate::forUser($this->other)->allows('view', [$record, $this->scope]));
        }
        $row = AcademicRecordReads::query(SubjectOffering::class, $this->owner, $this->scope)->addSelect('subject_offerings.credit_hours')->firstOrFail();
        $this->assertArrayHasKey('credit_hours', $row->getAttributes());
        $this->assertArrayNotHasKey('credit_hours', $row->toArray());
    }

    public function test_scope_mismatches_missing_scope_and_foreign_records_fail_closed(): void
    {
        $sectionB = DB::table('sections')->insertGetId(['name' => 'B', 'name_normalized' => 'b']);
        $cohortB = DB::table('cohorts')->insertGetId(['class_offering_id' => $this->scope['class_offering_id'], 'section_id' => $sectionB]);
        foreach ([['session_id' => $this->foreignScope['session_id']], ['class_offering_id' => $this->foreignScope['class_offering_id']],
            ['cohort_id' => $cohortB], ['section_id' => $sectionB], ['subject_offering_id' => $this->foreignScope['subject_offering_id']],
            ['teacher_user_id' => $this->otherProfile->id]] as $change) {
            foreach (array_keys($this->academicFields()) as $resource) {
                $scope = array_replace($this->scope, $change);
                $this->assertSame(0, AcademicRecordReads::query($resource, $this->owner, $scope)->count());
                $this->assertFalse(Gate::forUser($this->owner)->allows('view', [$this->records[$resource], $scope]));
            }
        }
        foreach (array_keys($this->academicFields()) as $resource) {
            $this->assertSame(0, AcademicRecordReads::query($resource, $this->owner)->count());
            if (isset($this->foreignRecords[$resource])) {
                $this->assertFalse(Gate::forUser($this->owner)->allows('view', [$this->foreignRecords[$resource], $this->scope]));
            }
        }
        $forged = clone $this->foreignRecords[SchoolClass::class];
        $forged->name = $this->records[SchoolClass::class]->name;
        $this->assertFalse(Gate::forUser($this->owner)->allows('view', [$forged, $this->scope]));
    }

    public function test_teacher_student_and_enrollment_reads_are_denied_even_for_an_assigned_cohort(): void
    {
        foreach ([Student::class, Enrollment::class] as $resource) {
            $this->assertFalse(Gate::forUser($this->owner)->allows('read-academic-records', [$resource, $this->scope]));
            $this->assertFalse(Gate::forUser($this->owner)->allows('view', [$this->records[$resource], $this->scope]));
            $this->assertSame([], AcademicRecordReads::query($resource, $this->owner, $this->scope)->get()->toArray());
        }
        $this->assertFalse(Gate::forUser(null)->allows('read-academic-records', [Student::class]));
        $this->assertSame([], AcademicRecordReads::query(Student::class, null)->get()->toArray());
    }

    public function test_official_teacher_profile_is_own_only_and_omits_private_paths_and_account_relations(): void
    {
        $this->assignment->forceFill(['status' => 'Ended'])->save();
        $this->assertTrue(Gate::forUser($this->owner)->allows('view', [$this->profile]));
        $this->assertFalse(Gate::forUser($this->owner)->allows('view', [$this->otherProfile]));
        $this->assertSame([$this->profile->id], AcademicRecordReads::query(Teacher::class, $this->owner)->pluck('users.id')->all());
        $row = AcademicRecordReads::query(Teacher::class, $this->owner)->with('user')
            ->addSelect(['users.photo_path', 'users.id as user_id', 'users.password', 'users.auth_version', 'users.remember_token'])->firstOrFail();
        $this->assertTrue($row->relationLoaded('user'));
        $payload = $row->toArray();
        foreach (['user', 'user_id', 'photo_path', 'password', 'auth_version', 'remember_token'] as $field) {
            $this->assertArrayNotHasKey($field, $payload);
        }
        $this->assertArrayHasKey('dob', $payload);
        $this->assertArrayHasKey('qualification', $payload);
        $this->assertStringNotContainsString($this->owner->password, json_encode($payload));
        $forged = clone $this->otherProfile;
        $forged->user_id = $this->owner->id;
        $this->assertFalse(Gate::forUser($this->owner)->allows('view', [$forged]));
        $this->assertTrue(Gate::forUser($this->admin)->allows('view', [$this->otherProfile]));
    }

    public function test_live_revocation_and_profile_unlinking_override_cached_principals(): void
    {
        DB::table('users')->where('id', $this->admin->id)->update(['auth_version' => 2]);
        $this->assertFalse(Gate::forUser($this->admin)->allows('read-academic-records', [Student::class]));
        $this->assertSame(0, AcademicRecordReads::query(Student::class, $this->admin)->count());
        foreach ([['status' => 'Disabled'], ['auth_version' => 2], ['must_change_password' => 1, 'temporary_password_expires_at' => now()->addDay()->format('Y-m-d H:i:s.u')]] as $change) {
            DB::table('users')->where('id', $this->owner->id)->update($change);
            $this->assertSame(0, AcademicRecordReads::query(Teacher::class, $this->owner)->count());
            $this->assertSame(0, AcademicRecordReads::query(Subject::class, $this->owner, $this->scope)->count());
            DB::table('users')->where('id', $this->owner->id)->update(['status' => 'Active', 'auth_version' => 1, 'must_change_password' => 0, 'temporary_password_expires_at' => null]);
        }
        $forgedAdmin = clone $this->owner;
        $forgedAdmin->role = 'Admin';
        $this->assertSame(0, AcademicRecordReads::query(Student::class, $forgedAdmin)->count());
        $this->rejected(fn () => DB::table('users')->where('id', $this->profile->id)->update(['teacher_code' => null]), 1644, 'Teacher identity is immutable');
        DB::table('users')->where('id', $this->owner->id)->update(['status' => 'Disabled']);
        $this->assertSame(0, AcademicRecordReads::query(Teacher::class, $this->owner)->count());
        $this->assertSame(0, AcademicRecordReads::query(Subject::class, $this->owner, $this->scope)->count());
    }

    public function test_sectionless_scope_has_no_fabricated_section_and_assignment_expiry_still_applies(): void
    {
        [$offering, $cohort] = $this->scope($this->scope['session_id'], 'Class 11');
        $subject = $this->subjectOffering($offering, 'MATH-11', 'Compulsory');
        $scope = ['session_id' => $this->scope['session_id'], 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'subject_offering_id' => $subject, 'section_id' => null];
        $assignment = $this->assign($this->profile, $scope);
        $this->assertSame(0, AcademicRecordReads::query(Section::class, $this->owner, $scope)->count());
        $row = AcademicRecordReads::query(Cohort::class, $this->owner, $scope)->firstOrFail()->toArray();
        $this->assertNull($row['section_id']);
        $this->assertArrayNotHasKey('section_key', $row);
        $this->assertSame([$subject], AcademicRecordReads::query(SubjectOffering::class, $this->owner, $scope)->pluck('id')->all());
        $assignment->forceFill(['ends_at' => now()])->save();
        $this->assertSame(0, AcademicRecordReads::query(SubjectOffering::class, $this->owner, $scope)->count());
    }

    public function test_test_only_http_profile_read_preserves_session_boundaries_and_safe_payload(): void
    {
        Route::get('/_record-read/teachers/{teacher}', function (Request $request, Teacher $teacher) {
            Gate::authorize('view', $teacher);

            return AcademicRecordReads::query(Teacher::class, $request->user())->findOrFail($teacher->getKey());
        })->middleware(['web', 'auth', EnsureStaffSession::class, EnsureStaffRole::class.':Teacher']);
        $url = '/_record-read/teachers/'.$this->profile->teacher_code;
        $this->signIn($this->owner);
        $this->getJson($url)->assertOk()->assertJsonMissingPath('user_id')->assertJsonMissingPath('photo_path')->assertJsonMissingPath('user');
        $this->get('/_record-read/teachers/'.$this->otherProfile->teacher_code)->assertForbidden();
        $this->withSession(['staff_auth_version' => 0]);
        $this->get($url)->assertRedirect('/login');
        $this->owner->forceFill(['must_change_password' => true, 'temporary_password_expires_at' => now()->addDay()])->save();
        $this->signIn($this->owner->fresh());
        $this->get($url)->assertRedirect(route('staff.password-required'));
        $this->post('/logout');
        $this->get($url)->assertRedirect('/login');
    }
}
