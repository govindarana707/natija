<?php

namespace Tests\Feature;

use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Students\EnrollStudent;
use App\Services\Students\WithdrawEnrollment;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicDatabaseTestCase;

class StudentWithdrawalTest extends AcademicDatabaseTestCase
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

    private function fixture(): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-07-01 18:20:00', 'UTC'));
        $student = $this->student();
        $session = $this->academicSession();
        [$offering,$cohort] = $this->scope($session);
        DB::table('academic_sessions')->where('id', $session)->update(['status' => 'Active']);
        $entry = app(EnrollStudent::class)->apply($this->admin->id, 1, $student, ['session_id' => $session, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'starts_on' => '2026-07-01', 'roll_mode' => 'Automatic', 'change_reason' => 'Synthetic entry']);

        return [$student, $entry];
    }

    public function test_withdrawal_preserves_identity_roll_and_confirmation_history(): void
    {
        [$student,$entry] = $this->fixture();
        $roll = DB::table('roll_allocations')->first();
        $confirmed = $entry->confirmed_by;
        $url = '/admin/students/'.$student.'/enrollments/'.$entry->id.'/withdraw';
        $this->postJson($url, ['reason' => 'Requested', 'expected_revision' => 1])->assertUnprocessable();
        $this->post($url, ['reason' => 'Requested withdrawal', 'expected_revision' => 1, 'confirmation' => 1])->assertRedirect();
        $fresh = $entry->fresh();
        $this->assertSame('Withdrawn', $fresh->status);
        $this->assertSame('2026-07-02', $fresh->ends_on->format('Y-m-d'));
        $this->assertSame(2, $fresh->revision);
        $this->assertSame($confirmed, $fresh->confirmed_by);
        $this->assertEquals($roll, DB::table('roll_allocations')->first());
        $this->assertDatabaseHas('students', ['student_code' => 'ST000001', 'status' => 'Active']);
        $this->postJson($url, ['reason' => 'Replay', 'expected_revision' => 1, 'confirmation' => 1])->assertForbidden();
        $this->assertDatabaseCount('audit_events', 3);
    }

    public function test_forgery_ineligible_session_and_teacher_denial(): void
    {
        [$student,$entry] = $this->fixture();
        $url = '/admin/students/'.$student.'/enrollments/'.$entry->id.'/withdraw';
        $data = ['reason' => 'Requested', 'expected_revision' => 1, 'confirmation' => 1];
        $this->postJson($url, $data + ['ends_on' => '2026-01-01'])->assertUnprocessable();
        DB::table('academic_sessions')->where('id', $entry->session_id)->update(['status' => 'Planned']);
        $this->postJson($url, $data)->assertUnprocessable();
        $this->admin->role = 'Teacher';
        $this->admin->save();
        $this->postJson($url, $data)->assertForbidden();
        $this->assertSame('Active', $entry->fresh()->status);
    }

    public function test_withdrawal_audit_failure_rolls_back_and_lock_blocks_concurrent_change(): void
    {
        [$student,$entry] = $this->fixture();
        $data = ['reason' => 'Requested', 'expected_revision' => 1, 'confirmation' => 1];
        $c = config('database.connections.academic_testing');
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'], $c['username'], $c['password']);
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM school_profile WHERE id=1 FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        try {
            app(WithdrawEnrollment::class)->apply($this->admin->id, 1, $student, $entry->id, $data);
            $this->fail('Expected contention');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            $pdo->rollBack();
        }
        DB::unprepared("CREATE TRIGGER reject_withdrawal BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic withdrawal failure'");
        try {
            app(WithdrawEnrollment::class)->apply($this->admin->id, 1, $student, $entry->id, $data);
            $this->fail('Expected rollback');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Synthetic withdrawal failure', $e->getMessage());
        }
        $this->assertSame('Active', $entry->fresh()->status);
        $this->assertNull($entry->fresh()->ends_on);
        $this->assertDatabaseCount('audit_events', 2);
    }
}
