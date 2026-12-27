<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\IdentifierSequence;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\User;
use App\Services\Students\RegisterStudent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicDatabaseTestCase;

class StudentRegistrationTest extends AcademicDatabaseTestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_000200_create_academic_scopes_and_curriculum.php', '2026_12_22_001600_create_audit_events.php',
            '2026_12_23_000100_add_temporary_password_expiry_to_users.php'] as $file) {
            $this->migrateFile($file);
        }
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'class.admin', 'password' => 'synthetic-password',
            'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->migrateFile('2026_12_22_000300_create_rolls_and_enrollments.php');
        $this->migrateFile('2026_12_22_000400_create_teacher_assignments_and_sequences.php');
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
    }

    private function input(array $changes = []): array
    {
        return array_replace(['full_name' => 'Synthetic Student', 'dob' => '2010-01-01', 'gender' => 'Owner supplied label', 'admission_date' => '2026-01-01', 'guardian_name' => 'Synthetic Guardian', 'guardian_contact' => '00000', 'address' => 'Synthetic Address'], $changes);
    }

    public function test_registration_issues_immutable_ids_and_only_identity_records(): void
    {
        $this->get('/admin/students/create')->assertOk()->assertSee('Register Student');
        $this->post('/admin/students', $this->input(['email' => 'CONTACT@EXAMPLE.TEST']))->assertRedirect();
        $student = Student::sole();
        $this->assertSame('ST000001', $student->student_code);
        $this->assertSame('contact@example.test', $student->email);
        $this->assertSame('Active', $student->status);
        $this->assertDatabaseCount('enrollments', 0);
        $this->assertDatabaseCount('roll_allocations', 0);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('identifier_sequences', ['kind' => 'Student', 'scope_key' => 'global', 'next_number' => 2]);
        $event = AuditEvent::sole();
        $this->assertSame($this->admin->id, $event->actor_id);
        $this->assertArrayNotHasKey('dob', $event->after_data);
        $this->patch('/admin/students/'.$student->id, ['student_code' => 'ST999999'])->assertStatus(405);
        $this->get('/admin/students/'.$student->id)->assertOk()->assertSee('No academic enrollments recorded.');
    }

    public function test_invalid_dates_required_optional_and_forged_fields_leave_no_records(): void
    {
        foreach ([['dob' => '2026-02-30'], ['dob' => '2027-01-01'], ['admission_date' => '0000-01-01'], ['gender' => ['forged']], ['full_name' => ''], ['email' => 'invalid'], ['guardian_contact' => str_repeat('x', 51)], ['student_code' => 'ST000020'], ['status' => 'Archived'], ['identity_revision' => 9], ['class_id' => 1], ['photo_path' => 'private/forged']] as $change) {
            $this->postJson('/admin/students', $this->input($change))->assertUnprocessable();
        }
        $this->assertDatabaseCount('students', 0);
        $this->assertDatabaseCount('identifier_sequences', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_sequence_reconciliation_exhaustion_and_rollback_fail_closed(): void
    {
        DB::unprepared("CREATE TRIGGER reject_registration_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit rejection'");
        try {
            app(RegisterStudent::class)->register($this->admin->id, 1, $this->input());
            $this->fail('Expected failed audit');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Synthetic audit rejection', $e->getMessage());
        }
        $this->assertDatabaseCount('students', 0);
        $this->assertDatabaseCount('identifier_sequences', 0);
        DB::unprepared('DROP TRIGGER reject_registration_audit');
        $this->student();
        $this->postJson('/admin/students', $this->input())->assertUnprocessable();
        IdentifierSequence::forceCreate(['kind' => 'Student', 'scope_key' => 'global', 'next_number' => 1]);
        $this->postJson('/admin/students', $this->input())->assertUnprocessable();
        IdentifierSequence::query()->update(['next_number' => 1000000]);
        $this->postJson('/admin/students', $this->input())->assertUnprocessable();
        $this->from('/admin/students/create')->post('/admin/students', $this->input())->assertSessionHasErrors('identity', null, 'studentRegistration');
        $this->assertDatabaseCount('students', 1);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_lock_contention_serializes_allocation_and_rechecks_authorization(): void
    {
        $c = config('database.connections.academic_testing');
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'], $c['username'], $c['password']);
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM school_profile WHERE id=1 FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        try {
            app(RegisterStudent::class)->register($this->admin->id, 1, $this->input());
            $this->fail('Expected lock contention');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            $pdo->rollBack();
        }
        $this->assertDatabaseCount('students', 0);
        $this->post('/admin/students', $this->input())->assertRedirect();
        $this->post('/admin/students', $this->input())->assertRedirect();
        $this->assertSame(['ST000001', 'ST000002'], Student::orderBy('id')->pluck('student_code')->all());
        $this->admin->role = 'Teacher';
        $this->admin->save();
        $this->postJson('/admin/students', $this->input())->assertForbidden();
        $this->get('/admin/students/create')->assertForbidden();
        $this->assertDatabaseCount('students', 2);
    }
}
