<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedStaffLifecycleTestCase;
use Tests\Support\CombinedTeacherFixtures;

class TeacherAcademicScopeTest extends CombinedStaffLifecycleTestCase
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
        $admin = CombinedTeacherFixtures::account(['name' => 'Synthetic Admin', 'username' => 'scope.admin', 'password' => 'synthetic-password', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->teacher = CombinedTeacherFixtures::account(['name' => 'Synthetic Teacher', 'username' => 'scope.teacher', 'password' => 'synthetic-password', 'role' => 'Teacher', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $profile = CombinedTeacherFixtures::create(['user_id' => $this->teacher->id, 'teacher_code' => 'TCH0001', 'full_name' => 'Synthetic Teacher', 'gender' => 'Test', 'dob' => '1990-01-01', 'phone' => '0000', 'address' => 'Private test', 'qualification' => 'Test', 'designation' => 'Teacher', 'joining_date' => '2025-01-01']);
        $session = $this->academicSession();
        [$offering, $cohort] = $this->scope($session);
        $subject = $this->subjectOffering($offering);
        $this->assignmentScope = ['session_id' => $session, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'subject_offering_id' => $subject, 'section_id' => null];
        $this->assignment = DB::table('teacher_assignments')->insertGetId(['teacher_user_id' => $profile->id, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'subject_offering_id' => $subject, 'starts_at' => now()->subDay(), 'status' => 'Active', 'reason' => 'Synthetic assignment', 'assigned_by' => $admin->id]);
        $this->actingAs($this->teacher)->withSession(['staff_auth_version' => 1]);
    }

    private function url(array $scope): string
    {
        $scope['section_id'] = $scope['section_id'] ?? '';

        return '/teacher/academic-scope?'.http_build_query($scope);
    }

    public function test_teacher_reads_only_exact_assignment_fields_with_sectionless_scope(): void
    {
        $this->getJson($this->url($this->assignmentScope))->assertOk()->assertJsonPath('sections', [])
            ->assertJsonPath('classes.0.name', 'Class 9')->assertJsonCount(1, 'offerings')
            ->assertJsonStructure(['classes' => [['id', 'name']], 'offerings' => [['id', 'session_id', 'class_id']], 'cohorts' => [['id', 'class_offering_id', 'section_id']]])
            ->assertJsonMissingPath('offerings.0.status')->assertJsonMissingPath('cohorts.0.status')->assertJsonMissingPath('classes.0.name_normalized');
        $this->getJson('/teacher/academic-scope')->assertUnprocessable();
        $this->getJson($this->url($this->assignmentScope + ['teacher_user_id' => $this->teacher->id]))->assertUnprocessable();
        foreach (['session_id', 'class_offering_id', 'cohort_id', 'subject_offering_id'] as $key) {
            $this->getJson($this->url(array_replace($this->assignmentScope, [$key => 999])))->assertForbidden();
        }
        $this->getJson($this->url(array_replace($this->assignmentScope, ['section_id' => 0])))->assertUnprocessable();
        $this->getJson($this->url(array_replace($this->assignmentScope, ['section_id' => 999])))->assertForbidden();
        $section = DB::table('sections')->insertGetId(['name' => 'A', 'name_normalized' => 'a']);
        $class = DB::table('classes')->insertGetId(['name' => 'Class 10', 'name_normalized' => 'class 10']);
        $offering = DB::table('class_offerings')->insertGetId(['session_id' => $this->assignmentScope['session_id'], 'class_id' => $class, 'section_mode' => 'Sectioned']);
        $cohort = DB::table('cohorts')->insertGetId(['class_offering_id' => $offering, 'section_id' => $section]);
        $subject = $this->subjectOffering($offering, 'SCI-10');
        DB::table('teacher_assignments')->insert(['teacher_user_id' => DB::table('teacher_assignments')->where('id', $this->assignment)->value('teacher_user_id'), 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'subject_offering_id' => $subject, 'starts_at' => now()->subDay(), 'status' => 'Active', 'reason' => 'Synthetic sectioned assignment', 'assigned_by' => DB::table('teacher_assignments')->where('id', $this->assignment)->value('assigned_by')]);
        $scope = ['session_id' => $this->assignmentScope['session_id'], 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'subject_offering_id' => $subject, 'section_id' => $section];
        $this->getJson($this->url($scope))->assertOk()->assertJsonPath('sections.0.name', 'A')->assertJsonPath('classes.0.name', 'Class 10');
        $this->getJson($this->url(array_replace($scope, ['cohort_id' => $this->assignmentScope['cohort_id']])))->assertForbidden();
    }

    public function test_other_teacher_inactive_future_expired_assignment_and_session_revocation_are_denied(): void
    {
        DB::table('teacher_assignments')->where('id', $this->assignment)->update(['starts_at' => now()->addDay()]);
        $this->getJson($this->url($this->assignmentScope))->assertForbidden();
        DB::table('teacher_assignments')->where('id', $this->assignment)->update(['starts_at' => now()->subDays(2), 'ends_at' => now()]);
        $this->getJson($this->url($this->assignmentScope))->assertForbidden();
        DB::table('teacher_assignments')->where('id', $this->assignment)->update(['ends_at' => null, 'status' => 'Ended']);
        $this->getJson($this->url($this->assignmentScope))->assertForbidden();
        $other = CombinedTeacherFixtures::account(['name' => 'Other Teacher', 'username' => 'other.teacher', 'password' => 'synthetic-password', 'role' => 'Teacher', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        CombinedTeacherFixtures::create(['user_id' => $other->id, 'teacher_code' => 'TCH0002', 'full_name' => 'Other Teacher', 'gender' => 'Test', 'dob' => '1990-01-01', 'phone' => '0000', 'address' => 'Private test', 'qualification' => 'Test', 'designation' => 'Teacher', 'joining_date' => '2025-01-01']);
        DB::table('teacher_assignments')->where('id', $this->assignment)->update(['status' => 'Active']);
        $this->actingAs($other)->withSession(['staff_auth_version' => 1]);
        $this->getJson($this->url($this->assignmentScope))->assertForbidden();
        $this->teacher->auth_version = 2;
        $this->teacher->save();
        $this->actingAs($this->teacher)->withSession(['staff_auth_version' => 1]);
        $this->get($this->url($this->assignmentScope))->assertRedirect('/login');
    }
}
