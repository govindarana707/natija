<?php

namespace Tests\Feature;

use App\Models\SchoolProfile;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedStaffLifecycleTestCase;
use Tests\Support\CombinedTeacherFixtures;

class TeachersTest extends CombinedStaffLifecycleTestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_000200_create_academic_scopes_and_curriculum.php', '2026_12_22_001600_create_audit_events.php',
            '2026_12_23_000100_add_temporary_password_expiry_to_users.php'] as $file) {
            $this->migrateFile($file);
        }
        $this->migrateFile('2026_12_22_000400_create_teacher_assignments_and_sequences.php');
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'class.admin', 'password' => 'synthetic-password',
            'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
    }

    private function profile(string $code = 'TCH0001', array $changes = []): Teacher
    {
        return CombinedTeacherFixtures::create(array_replace(['teacher_code' => $code, 'full_name' => 'Synthetic Teacher', 'gender' => 'Test label', 'dob' => '1990-01-01', 'phone' => '00000', 'email' => 'contact@example.test', 'address' => 'Synthetic Address', 'qualification' => 'Test qualification', 'designation' => 'Teacher', 'joining_date' => '2025-01-01', 'employment_status' => 'Active', 'photo_path' => 'private/teacher-photo'], $changes));
    }

    public function test_listing_projection_filters_pagination_and_empty_states(): void
    {
        $this->get('/admin/teachers')->assertOk()->assertSee('No teachers match this selection.');
        foreach (range(1, 16) as $n) {
            $this->profile('TCH'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), ['employment_status' => $n === 16 ? 'OnLeave' : 'Active']);
        }
        $this->get('/admin/teachers')->assertOk()->assertSee('16 matching / 16 teachers')->assertViewHas('teachers', function ($rows) {
            $this->assertCount(15, $rows);
            $this->assertArrayNotHasKey('photo_path', $rows->first()->toArray());
            $this->assertArrayNotHasKey('user_id', $rows->first()->toArray());

            return true;
        });
        $this->get('/admin/teachers?page=2')->assertOk()->assertViewHas('teachers', fn ($rows) => $rows->count() === 1);
        $this->get('/admin/teachers?status=OnLeave&search=TCH')->assertOk()->assertSee('1 matching / 16 teachers');
        $this->getJson('/admin/teachers?status=Inactive')->assertUnprocessable();
        $this->getJson('/admin/teachers?search[]=forged')->assertUnprocessable();
        $this->get('/admin/teachers?page=999')->assertNotFound();
    }

    public function test_details_separate_official_profile_account_and_assignments_without_secrets(): void
    {
        $user = $this->account(['name' => 'Synthetic Staff', 'username' => 'linked.teacher', 'email' => 'login-private@example.test', 'password' => 'synthetic-secret', 'remember_token' => 'PRIVATE-REMEMBER', 'role' => 'Teacher', 'status' => 'Active', 'auth_version' => 1, 'must_change_password' => false]);
        $teacher = $this->profile('TCH0001', ['user_id' => $user->id]);
        $this->get('/admin/teachers/'.$teacher->teacher_code)->assertOk()->assertSee('Teacher details')->assertSee('Test qualification')->assertSee('contact@example.test')->assertSee('Staff account')->assertSee('No assignments recorded.')->assertDontSee('login-private@example.test')->assertDontSee('PRIVATE-REMEMBER')->assertDontSee('private/teacher-photo')->assertDontSee($user->password);
        $session = $this->academicSession();
        [$offering,$cohort] = $this->scope($session);
        $subject = $this->subjectOffering($offering, 'SYN-9', 'Compulsory');
        DB::table('teacher_assignments')->insert(['teacher_user_id' => $teacher->id, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'subject_offering_id' => $subject, 'status' => 'Ended', 'starts_at' => '2026-05-01 00:00:00', 'ends_at' => '2026-06-01 00:00:00', 'reason' => 'Private assignment reason', 'assigned_by' => $this->admin->id]);
        $this->get('/admin/teachers/'.$teacher->teacher_code)->assertOk()->assertSee('SYN-9')->assertSee('Ended')->assertDontSee('Private assignment reason')->assertViewHas('assignments', function ($rows) {
            $this->assertArrayNotHasKey('assigned_by', $rows->first()->toArray());
            $this->assertArrayNotHasKey('reason', $rows->first()->toArray());

            return true;
        });
        $this->actingAs($user)->withSession(['staff_auth_version' => 1]);
        $this->get('/admin/teachers')->assertForbidden();
        $this->get('/admin/teachers/'.$teacher->teacher_code)->assertForbidden();
        $this->get('/admin/teachers/999999')->assertForbidden();
    }

    public function test_guest_and_session_boundaries_are_preserved(): void
    {
        $this->admin->auth_version = 2;
        $this->admin->save();
        $this->get('/admin/teachers')->assertRedirect('/login');
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 2]);
        $this->admin->status = 'Disabled';
        $this->admin->save();
        $this->get('/admin/teachers/1')->assertRedirect('/login');
        Auth::logout();
        $this->get('/admin/teachers')->assertRedirect('/login');
    }
}
