<?php

namespace Tests\Feature;

use App\Models\GradingPolicy;
use App\Models\SchoolProfile;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExaminationDatabaseTestCase;

class InitialGradingPolicyTest extends ExaminationDatabaseTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_000800_create_grading_bands.php', '2026_12_22_001600_create_audit_events.php', '2026_12_23_000100_add_temporary_password_expiry_to_users.php'] as $file) {
            $this->migrateFile($file);
        }
        $this->withoutVite();
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'grade.admin', 'password' => 'synthetic-password', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
    }

    public function test_explicit_provision_creates_exact_versioned_bands_and_retries_without_overwrite(): void
    {
        $this->get('/admin/examinations')->assertOk()->assertSee('Provision Approved Policy');
        $this->assertDatabaseCount('grading_policies', 0);
        $data = ['confirmed' => 1, 'reason' => 'Explicit synthetic approval'];
        $this->post('/admin/grading-policies/initial', $data)->assertRedirect();
        $policy = GradingPolicy::sole();
        $this->assertSame('Active', $policy->status);
        $this->assertSame(1, $policy->version);
        $this->assertSame($this->admin->id, $policy->approved_by);
        $this->assertDatabaseCount('grading_bands', 8);
        $this->assertDatabaseHas('grading_bands', ['grade_code' => 'NG', 'lower_percent' => '0.00', 'upper_percent' => '35.00', 'grade_point' => null]);
        $this->assertDatabaseHas('grading_bands', ['grade_code' => 'A+', 'lower_percent' => '90.00', 'upper_percent' => '100.00', 'upper_inclusive' => 1, 'grade_point' => '4.00']);
        $this->post('/admin/grading-policies/initial', $data)->assertRedirect();
        $this->assertDatabaseCount('grading_policies', 1);
        $this->assertDatabaseCount('audit_events', 1);
    }

    public function test_no_unapproved_thresholds_roles_or_stale_sessions_can_provision(): void
    {
        $this->postJson('/admin/grading-policies/initial', ['confirmed' => 1, 'reason' => 'Test', 'bands' => []])->assertUnprocessable();
        $this->postJson('/admin/grading-policies/initial', ['confirmed' => 0, 'reason' => 'Test'])->assertUnprocessable();
        $this->admin->role = 'Teacher';
        $this->admin->save();
        $this->postJson('/admin/grading-policies/initial', ['confirmed' => 1, 'reason' => 'Test'])->assertForbidden();
        $this->admin->forceFill(['role' => 'Admin', 'auth_version' => 2])->save();
        $this->post('/admin/grading-policies/initial', ['confirmed' => 1, 'reason' => 'Test'])->assertRedirect('/login');
        $this->assertDatabaseCount('grading_policies', 0);
    }

    public function test_atomic_audit_and_referenced_policy_immutability(): void
    {
        DB::unprepared("CREATE TRIGGER reject_initial_grade_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic grading audit failure'");
        $this->postJson('/admin/grading-policies/initial', ['confirmed' => 1, 'reason' => 'Test'])->assertStatus(500);
        $this->assertDatabaseCount('grading_policies', 0);
        $this->assertDatabaseCount('grading_bands', 0);
        DB::unprepared('DROP TRIGGER reject_initial_grade_audit');
        $this->post('/admin/grading-policies/initial', ['confirmed' => 1, 'reason' => 'Test'])->assertRedirect();
        $session = $this->academicSession();
        [$offering] = $this->scope($session);
        $exam = DB::table('examinations')->insertGetId($this->examRow($session));
        DB::table('exam_classes')->insert($this->examClassRow($exam, $session, $offering));
        foreach (['grading_policies', 'grading_bands'] as $table) {
            try {
                DB::table($table)->update($table === 'grading_policies' ? ['display_places' => 3] : ['grade_point' => '3.99']);
                $this->fail('Expected immutable referenced grading evidence');
            } catch (QueryException $e) {
                $this->assertStringContainsString('immutable', $e->getMessage());
            }
        }
    }
}
