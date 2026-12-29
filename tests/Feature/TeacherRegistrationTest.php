<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\IdentifierSequence;
use App\Models\SchoolProfile;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Teachers\RegisterTeacher;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedStaffLifecycleTestCase;
use Tests\Support\CombinedTeacherFixtures;

class TeacherRegistrationTest extends CombinedStaffLifecycleTestCase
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

    private function input(array $changes = []): array
    {
        return array_replace(['username' => 'registered.teacher', 'full_name' => 'Synthetic Teacher', 'gender' => 'Owner supplied label', 'dob' => '1990-01-01', 'phone' => '00000', 'address' => 'Synthetic Address', 'qualification' => 'Synthetic qualification', 'designation' => 'Teacher', 'joining_date' => '2025-01-01'], $changes);
    }

    public function test_registration_issues_permanent_teacher_code_with_account_and_no_assignment(): void
    {
        $this->get('/admin/teachers/create')->assertOk()->assertSee('Register Teacher');
        $this->post('/admin/teachers', $this->input(['email' => 'CONTACT@EXAMPLE.TEST', 'full_name' => "  Synthetic E\u{0301}ducator  "]))->assertOk()->assertHeader('Pragma', 'no-cache');
        $teacher = Teacher::sole();
        $this->assertSame('TCH0001', $teacher->teacher_code);
        $this->assertSame("Synthetic \u{00c9}ducator", $teacher->full_name);
        $this->assertSame('contact@example.test', $teacher->email);
        $this->assertSame($teacher->id, $teacher->user_id);
        $this->assertTrue($teacher->user->must_change_password);
        $this->assertNull($teacher->user->email);
        $this->assertNull($teacher->photo_path);
        $this->assertSame('Active', $teacher->employment_status);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('teacher_assignments', 0);
        $this->assertDatabaseHas('identifier_sequences', ['kind' => 'Teacher', 'scope_key' => 'global', 'next_number' => 2]);
        $this->assertDatabaseHas('audit_events', ['entity_type' => 'User', 'actor_id' => $this->admin->id, 'action' => 'teacher.registered']);
        $audit = AuditEvent::where('action', 'teacher.registered')->sole();
        $this->assertArrayNotHasKey('dob', $audit->after_data);
        $this->assertArrayNotHasKey('phone', $audit->after_data);
        $this->assertArrayNotHasKey('password', $audit->after_data);
        $this->patch('/admin/teachers/'.$teacher->teacher_code, ['teacher_code' => 'TCH9999'])->assertStatus(405);
        $this->get('/admin/teachers/'.$teacher->teacher_code)->assertOk()->assertSee('Teacher / Active')->assertSee('No assignments recorded.');
    }

    public function test_required_date_optional_and_forbidden_fields_are_validated(): void
    {
        foreach ([['full_name' => ''], ['gender' => ['forged']], ['phone' => str_repeat('x', 31)], ['dob' => '2026-02-30'], ['dob' => '2026-01-01'], ['joining_date' => '0000-01-01'], ['email' => 'invalid'], ['teacher_code' => 'TCH0009'], ['user_id' => 1], ['employment_status' => 'Retired'], ['photo_path' => 'private/forged'], ['password' => 'forged'], ['username' => 'bad user'], ['legacy_teacher_id' => 7]] as $change) {
            $this->postJson('/admin/teachers', $this->input($change))->assertUnprocessable();
        }
        $this->assertSame(0, Teacher::count());
        $this->assertDatabaseCount('identifier_sequences', 0);
        $this->assertDatabaseCount('audit_events', 0);
        $this->from('/admin/teachers/create')->post('/admin/teachers', $this->input(['qualification' => '']))->assertSessionHasErrors('qualification', null, 'teacherRegistration');
        $this->get('/admin/teachers/create')->assertOk()->assertSee('data-open-academic-form');
    }

    public function test_audit_failure_and_sequence_reconciliation_fail_closed(): void
    {
        DB::unprepared("CREATE TRIGGER reject_teacher_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic teacher audit failure'");
        try {
            app(RegisterTeacher::class)->register($this->admin->id, 1, $this->input());
            $this->fail('Expected rollback');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Synthetic teacher audit failure', $e->getMessage());
        }
        $this->assertSame(0, Teacher::count());
        $this->assertDatabaseCount('identifier_sequences', 0);
        DB::unprepared('DROP TRIGGER reject_teacher_audit');
        CombinedTeacherFixtures::create($this->input() + ['teacher_code' => 'TCH0001']);
        $this->postJson('/admin/teachers', $this->input())->assertUnprocessable();
        IdentifierSequence::forceCreate(['kind' => 'Teacher', 'scope_key' => 'global', 'next_number' => 1]);
        $this->postJson('/admin/teachers', $this->input())->assertUnprocessable();
        IdentifierSequence::query()->update(['next_number' => 10000]);
        $this->postJson('/admin/teachers', $this->input())->assertUnprocessable();
        $this->assertSame(1, Teacher::count());
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_concurrent_scope_lock_and_unauthorized_registration(): void
    {
        $c = config('database.connections.academic_testing');
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'], $c['username'], $c['password']);
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM school_profile WHERE id=1 FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        try {
            app(RegisterTeacher::class)->register($this->admin->id, 1, $this->input());
            $this->fail('Expected lock contention');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            $pdo->rollBack();
        }
        $this->assertSame(0, Teacher::count());
        $this->post('/admin/teachers', $this->input())->assertOk();
        $this->post('/admin/teachers', $this->input(['username' => 'second.teacher']))->assertOk();
        $this->assertSame(['TCH0001', 'TCH0002'], Teacher::orderBy('id')->pluck('teacher_code')->all());
        $teacherActor = Teacher::firstOrFail()->user;
        $teacherActor->forceFill(['must_change_password' => false, 'temporary_password_expires_at' => null])->save();
        $this->actingAs($teacherActor)->withSession(['staff_auth_version' => 1]);
        $this->postJson('/admin/teachers', $this->input())->assertForbidden();
        $this->get('/admin/teachers/create')->assertForbidden();
        $this->assertSame(2, Teacher::count());
    }

    public function test_disabled_revoked_and_first_login_accounts_cannot_register(): void
    {
        foreach ([['status' => 'Disabled'], ['auth_version' => 2], ['must_change_password' => true, 'temporary_password_expires_at' => now()->addHour()]] as $change) {
            $this->admin->forceFill(['role' => 'Admin', 'status' => 'Active', 'auth_version' => 1, 'must_change_password' => false, 'temporary_password_expires_at' => null])->save();
            $this->admin->forceFill($change)->save();
            $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
            $this->post('/admin/teachers', $this->input())->assertRedirect(isset($change['must_change_password']) ? '/staff/password-change-required' : '/login');
        }
        $this->assertSame(0, Teacher::count());
        $this->assertDatabaseCount('identifier_sequences', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }
}
