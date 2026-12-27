<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\User;
use App\Services\Students\TeacherRoster;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicDatabaseTestCase;

class TeacherClassesTest extends AcademicDatabaseTestCase
{
    private User $teacher;

    private array $assignmentScope;

    private int $assignment;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_000200_create_academic_scopes_and_curriculum.php', '2026_12_22_000400_create_teacher_assignments_and_sequences.php', '2026_12_23_000100_add_temporary_password_expiry_to_users.php'] as $file) {
            $this->migrateFile($file);
        }
        $admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'scope.admin', 'password' => 'synthetic-password', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->teacher = User::forceCreate(['name' => 'Synthetic Teacher', 'username' => 'scope.teacher', 'password' => 'synthetic-password', 'role' => 'Teacher', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $profile = Teacher::forceCreate(['user_id' => $this->teacher->id, 'teacher_code' => 'TCH0001', 'full_name' => 'Synthetic Teacher', 'gender' => 'Test', 'dob' => '1990-01-01', 'phone' => '0000', 'address' => 'Private test', 'qualification' => 'Test', 'designation' => 'Teacher', 'joining_date' => '2025-01-01']);
        $this->migrateFile('2026_12_22_000300_create_rolls_and_enrollments.php');
        $session = $this->academicSession();
        DB::table('academic_sessions')->where('id', $session)->update(['status' => 'Active']);
        [$offering, $cohort] = $this->scope($session);
        $subject = $this->subjectOffering($offering, 'MATH-9', 'Compulsory');
        $this->assignmentScope = ['session_id' => $session, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'subject_offering_id' => $subject, 'section_id' => null];
        $this->assignment = DB::table('teacher_assignments')->insertGetId(['teacher_id' => $profile->id, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'subject_offering_id' => $subject, 'starts_at' => now()->subDay(), 'status' => 'Active', 'reason' => 'Synthetic assignment', 'assigned_by' => $admin->id]);
        $this->actingAs($this->teacher)->withSession(['staff_auth_version' => 1]);
    }

    private function enrolled(string $code = 'ST000001', ?array $scope = null): int
    {
        $id = $this->student($code);
        $scope = $scope ?? $this->assignmentScope;
        $roll = DB::table('roll_allocations')->insertGetId($this->rollRow($scope['cohort_id'], $id, 1, (string) $id));
        DB::table('enrollments')->insert($this->enrollmentRow($scope['session_id'], $scope['class_offering_id'], $scope['cohort_id'], $id, 1) + ['status' => 'Active', 'roll_allocation_id' => $roll]);
        DB::table('students')->where('id', $id)->update(['photo_path' => 'private/hidden-photo']);

        return $id;
    }

    public function test_roster_and_counts_select_only_the_five_approved_fields(): void
    {
        $this->enrolled();
        $url = '/teacher/classes/'.$this->assignment.'/roster';
        $this->get('/teacher/classes')->assertOk()->assertSee('View Roster')->assertSee('1 assignments')->assertSee('<a class="dropdown-item" href="'.route('teacher.profile').'">Account settings</a>', false)->assertDontSee('data-preview-title="Account settings"', false);
        $this->get($url)->assertOk()->assertSee('ST000001')->assertSee('Sectionless')->assertDontSee('2010-01-01')->assertDontSee('Synthetic Guardian')->assertDontSee('private/hidden-photo')->assertViewHas('rows', function ($rows) {
            $this->assertSame(['student_id', 'full_name', 'roll_number', 'class', 'section'], array_keys((array) $rows->first()));

            return true;
        });
        $this->getJson($url.'?search=ST000001')->assertUnprocessable();
        $this->getJson($url.'?student_id=1')->assertUnprocessable();
        $this->post($url)->assertStatus(405);
        $this->get('/admin/students/1')->assertForbidden();
        $this->get('/teacher/classes/999999/roster')->assertForbidden();
    }

    public function test_optional_applicability_and_current_enrollment_only(): void
    {
        $one = $this->enrolled();
        $two = $this->enrolled('ST000002');
        $url = '/teacher/classes/'.$this->assignment.'/roster';
        DB::table('subject_offerings')->where('id', $this->assignmentScope['subject_offering_id'])->update(['requirement_kind' => 'Optional']);
        $this->get($url)->assertOk()->assertSee('No currently eligible students');
        $enrollment = DB::table('enrollments')->where('student_id', $one)->value('id');
        $choice = DB::table('enrollment_subject_choices')->insertGetId(['enrollment_id' => $enrollment, 'class_offering_id' => $this->assignmentScope['class_offering_id'], 'subject_offering_id' => $this->assignmentScope['subject_offering_id'], 'selected_at' => now()->subDay(), 'selected_by' => 1]);
        $this->get($url)->assertOk()->assertSee('ST000001')->assertDontSee('ST000002');
        DB::table('enrollment_subject_choices')->where('id', $choice)->update(['ended_at' => now()->subSecond()]);
        $this->get($url)->assertOk()->assertSee('No currently eligible students');
        DB::table('subject_offerings')->where('id', $this->assignmentScope['subject_offering_id'])->update(['requirement_kind' => 'Compulsory']);
        DB::table('enrollments')->where('student_id', $one)->update(['status' => 'Withdrawn', 'ends_on' => now()->format('Y-m-d')]);
        DB::table('enrollments')->where('student_id', $two)->update(['status' => 'Pending']);
        $this->get($url)->assertOk()->assertSee('No currently eligible students');
    }

    public function test_reassignment_revocation_and_query_time_revalidation(): void
    {
        $this->enrolled();
        $service = app(TeacherRoster::class);
        $assignment = $service->assignment($this->teacher, $this->assignment);
        $query = $service->query($this->teacher, $assignment);
        DB::table('teacher_assignments')->where('id', $this->assignment)->update(['status' => 'Ended']);
        $this->assertSame(0, $query->count());
        $this->get('/teacher/classes/'.$this->assignment.'/roster')->assertForbidden();
        DB::table('teacher_assignments')->where('id', $this->assignment)->update(['status' => 'Active', 'starts_at' => now()->addDay()]);
        $this->get('/teacher/classes/'.$this->assignment.'/roster')->assertForbidden();
        $this->app['env'] = 'production';
        $this->get('/teacher/classes')->assertNotFound();
        $this->app['env'] = 'testing';
    }

    public function test_sectioned_roster_paginates_without_exposing_old_enrollment(): void
    {
        $session = $this->assignmentScope['session_id'];
        $section = DB::table('sections')->insertGetId(['name' => 'A', 'name_normalized' => 'a']);
        $class = DB::table('classes')->insertGetId(['name' => 'Class 10', 'name_normalized' => 'class 10']);
        $offering = DB::table('class_offerings')->insertGetId(['session_id' => $session, 'class_id' => $class, 'section_mode' => 'Sectioned']);
        $cohort = DB::table('cohorts')->insertGetId(['class_offering_id' => $offering, 'section_id' => $section]);
        $subject = $this->subjectOffering($offering, 'SCI-10', 'Compulsory');
        $profile = DB::table('teacher_assignments')->where('id', $this->assignment)->value('teacher_id');
        $assignment = DB::table('teacher_assignments')->insertGetId(['teacher_id' => $profile, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'subject_offering_id' => $subject, 'starts_at' => now()->subDay(), 'status' => 'Active', 'reason' => 'Synthetic sectioned scope', 'assigned_by' => 1]);
        $scope = ['session_id' => $session, 'class_offering_id' => $offering, 'cohort_id' => $cohort];
        foreach (range(1, 17) as $n) {
            $this->enrolled('ST'.str_pad((string) $n, 6, '0', STR_PAD_LEFT), $scope);
        }
        $url = '/teacher/classes/'.$assignment.'/roster';
        $this->get($url)->assertOk()->assertSee('Class 10')->assertViewHas('rows', fn ($rows) => $rows->total() === 17 && $rows->count() === 15);
        $this->get($url.'?page=2')->assertOk()->assertViewHas('rows', fn ($rows) => $rows->count() === 2);
        DB::table('enrollments')->where('student_id', 1)->update(['status' => 'Transferred', 'ends_on' => now()->format('Y-m-d')]);
        $this->get($url)->assertOk()->assertDontSee('ST000001')->assertViewHas('rows', fn ($rows) => $rows->total() === 16);
        $this->get('/teacher/classes/'.$this->assignment.'/roster')->assertOk()->assertSee('No currently eligible students');
    }

    public function test_reassignment_ends_old_access_and_grants_only_new_owner_scope(): void
    {
        $this->enrolled();
        $other = User::forceCreate(['name' => 'Other Teacher', 'username' => 'other.roster.teacher', 'password' => 'synthetic-password', 'role' => 'Teacher', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $profile = Teacher::where('user_id', $this->teacher->id)->firstOrFail()->replicate();
        $profile->forceFill(['teacher_code' => 'TCH0002', 'user_id' => $other->id])->save();
        DB::table('teacher_assignments')->where('id', $this->assignment)->update(['status' => 'Ended', 'ends_at' => now()]);
        $scope = $this->assignmentScope;
        $new = DB::table('teacher_assignments')->insertGetId(['teacher_id' => $profile->id, 'class_offering_id' => $scope['class_offering_id'], 'cohort_id' => $scope['cohort_id'], 'subject_offering_id' => $scope['subject_offering_id'], 'starts_at' => now(), 'status' => 'Active', 'reason' => 'Synthetic reassignment', 'assigned_by' => 1]);
        $this->get('/teacher/classes/'.$this->assignment.'/roster')->assertForbidden();
        $this->get('/teacher/classes/'.$new.'/roster')->assertForbidden();
        $this->actingAs($other)->withSession(['staff_auth_version' => 1]);
        $this->get('/teacher/classes/'.$this->assignment.'/roster')->assertForbidden();
        $this->get('/teacher/classes/'.$new.'/roster')->assertOk()->assertSee('ST000001');
    }
}
