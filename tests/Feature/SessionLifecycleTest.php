<?php

namespace Tests\Feature;

use App\Models\AcademicSession;
use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Academic\SessionLifecycle;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicDatabaseTestCase;

class SessionLifecycleTest extends AcademicDatabaseTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_000200_create_academic_scopes_and_curriculum.php', '2026_12_22_000450_create_grading_policies.php',
            '2026_12_22_000500_create_examination_scopes.php', '2026_12_22_001600_create_audit_events.php',
            '2026_12_23_000100_add_temporary_password_expiry_to_users.php'] as $file) {
            $this->migrateFile($file);
        }
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Test Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'test.admin', 'password' => 'synthetic-password',
            'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
    }

    private function planned(string $label = '2083', string $start = '2026-04-14', string $end = '2027-04-13'): AcademicSession
    {
        return AcademicSession::create(['label' => $label, 'starts_on' => $start, 'ends_on' => $end]);
    }

    public function test_planned_ranges_edits_and_dependency_protection(): void
    {
        $session = $this->planned();
        $this->postJson('/admin/academic-sessions', ['label' => '2084', 'starts_on' => '2027-04-13', 'ends_on' => '2028-01-01'])->assertUnprocessable()->assertJsonValidationErrors('starts_on');
        $this->get("/admin/academic-sessions/{$session->id}/edit")->assertOk()->assertSee('Edit Planned Session');
        $data = ['label' => '2083-84', 'starts_on' => '2026-04-15', 'ends_on' => '2027-04-13'];
        $this->patch("/admin/academic-sessions/{$session->id}", $data)->assertRedirect();
        $this->assertSame('2083-84', $session->fresh()->label);
        $this->planned('2085', '2028-01-01', '2029-01-01');
        $this->patchJson("/admin/academic-sessions/{$session->id}", array_replace($data, ['ends_on' => '2028-01-01']))->assertUnprocessable();
        $this->scope($session->id);
        $this->patchJson("/admin/academic-sessions/{$session->id}", $data)->assertUnprocessable()->assertJsonValidationErrors('label');
        $this->assertDatabaseCount('audit_events', 1);
    }

    public function test_activation_requires_confirmation_never_closes_another_and_preserves_history(): void
    {
        $first = $this->planned();
        $other = $this->planned('2084', '2027-04-14', '2028-04-13');
        $this->postJson("/admin/academic-sessions/{$first->id}/activate", [])->assertUnprocessable();
        $this->post("/admin/academic-sessions/{$first->id}/activate", ['confirmation' => 1])->assertRedirect();
        $this->assertSame('Active', $first->fresh()->status);
        $this->postJson("/admin/academic-sessions/{$other->id}/activate", ['confirmation' => 1])->assertUnprocessable();
        $this->postJson("/admin/academic-sessions/{$first->id}/activate", ['confirmation' => 1])->assertForbidden();
        $this->patchJson("/admin/academic-sessions/{$first->id}", ['label' => 'forged'])->assertForbidden();
        $other->status = 'Completed';
        $other->save();
        $this->get('/admin/academic-sessions')->assertOk()->assertSee('Closed')->assertSee('Close (pending readiness)');
        $this->postJson("/admin/academic-sessions/{$other->id}/activate", ['confirmation' => 1])->assertForbidden();
        $this->delete("/admin/academic-sessions/{$other->id}")->assertStatus(405);
        $this->assertDatabaseCount('audit_events', 1);
    }

    public function test_unauthorized_and_forged_operations_cannot_mutate(): void
    {
        $session = $this->planned();
        $this->postJson("/admin/academic-sessions/{$session->id}/activate", ['confirmation' => 1, 'status' => 'Completed'])->assertUnprocessable();
        $this->admin->role = 'Teacher';
        $this->admin->save();
        $this->postJson("/admin/academic-sessions/{$session->id}/activate", ['confirmation' => 1])->assertForbidden();
        $this->get("/admin/academic-sessions/{$session->id}/edit")->assertForbidden();
        $this->patchJson("/admin/academic-sessions/{$session->id}", ['label' => 'forged'])->assertForbidden();
        $this->assertSame('Planned', $session->fresh()->status);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_audit_failure_rolls_back_activation(): void
    {
        $session = $this->planned();
        DB::unprepared("CREATE TRIGGER test_reject_session_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic audit failure'");
        try {
            app(SessionLifecycle::class)->apply($this->admin->id, 1, $session->id, 'activate');
            $this->fail('Expected failed audit.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Synthetic audit failure', $e->getMessage());
        }
        $this->assertSame('Planned', $session->fresh()->status);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_singleton_lock_serializes_session_writers(): void
    {
        $session = $this->planned();
        $config = config('database.connections.academic_testing');
        $other = new \PDO('mysql:host='.$config['host'].';port='.$config['port'].';dbname='.$config['database'], $config['username'], $config['password']);
        $other->beginTransaction();
        $other->query('SELECT id FROM school_profile WHERE id=1 FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        try {
            app(SessionLifecycle::class)->apply($this->admin->id, 1, $session->id, 'activate');
            $this->fail('Expected concurrent writer lock.');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            $other->rollBack();
        }
        $this->assertSame('Planned', $session->fresh()->status);
        app(SessionLifecycle::class)->apply($this->admin->id, 1, $session->id, 'activate');
        $this->assertSame('Active', $session->fresh()->status);
    }
}
