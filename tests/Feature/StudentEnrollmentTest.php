<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\RollAllocation;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\User;
use App\Services\Students\EnrollStudent;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicDatabaseTestCase;

class StudentEnrollmentTest extends AcademicDatabaseTestCase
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

    private function setupScope(string $status = 'Planned'): array
    {
        $this->freezeTime();
        $this->travelTo(CarbonImmutable::parse('2026-07-01 18:20:00', 'UTC'));
        $student = $this->student();
        $session = $this->academicSession();
        [$offering,$cohort] = $this->scope($session);
        DB::table('academic_sessions')->where('id', $session)->update(['status' => $status]);

        return [$student, ['session_id' => $session, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'starts_on' => '2026-07-02', 'roll_mode' => 'Automatic', 'change_reason' => 'Synthetic initial entry']];
    }

    public function test_pending_entry_reserves_roll_duplicate_is_denied_and_activation_revalidates(): void
    {
        [$id,$data] = $this->setupScope();
        $this->post('/admin/students/'.$id.'/enrollments', $data)->assertRedirect();
        $entry = Enrollment::sole();
        $this->assertSame('Pending', $entry->status);
        $this->assertDatabaseHas('roll_allocations', ['roll_number' => '1', 'student_id' => $id]);
        $this->postJson('/admin/students/'.$id.'/enrollments', $data)->assertUnprocessable();
        $url = '/admin/students/'.$id.'/enrollments/'.$entry->id.'/activate';
        $this->postJson($url, [])->assertUnprocessable();
        $this->postJson($url, ['confirmation' => 1])->assertUnprocessable();
        $this->post('/admin/academic-sessions/'.$data['session_id'].'/activate', ['confirmation' => 1])->assertRedirect();
        $this->assertSame('Pending', $entry->fresh()->status);
        $this->post($url, ['confirmation' => 1])->assertRedirect();
        $this->assertSame('Active', $entry->fresh()->status);
        $this->assertDatabaseCount('audit_events', 4);
        $this->assertDatabaseCount('roll_allocations', 1);
        $this->get('/admin/students/'.$id)->assertOk()->assertSee('Sectionless');
    }

    public function test_manual_forward_only_rolls_and_business_date_boundaries(): void
    {
        [$id,$data] = $this->setupScope('Active');
        $this->post('/admin/students/'.$id.'/enrollments', array_replace($data, ['roll_mode' => 'Manual', 'roll_number' => '9']))->assertRedirect();
        $this->assertSame('Active', Enrollment::sole()->status);
        DB::table('enrollments')->where('student_id', $id)->update(['status' => 'Completed', 'ends_on' => '2026-07-02']);
        $other = $this->student('ST000002');
        $this->postJson('/admin/students/'.$other.'/enrollments', array_replace($data, ['roll_mode' => 'Manual', 'roll_number' => '09']))->assertUnprocessable();
        $this->postJson('/admin/students/'.$other.'/enrollments', array_replace($data, ['roll_mode' => 'Manual', 'roll_number' => '9']))->assertUnprocessable();
        $this->postJson('/admin/students/'.$other.'/enrollments', array_replace($data, ['roll_mode' => 'Manual', 'roll_number' => '8']))->assertUnprocessable();
        $this->post('/admin/students/'.$other.'/enrollments', array_replace($data, ['starts_on' => '2026-07-03']))->assertRedirect();
        $this->assertDatabaseHas('roll_allocations', ['student_id' => $other, 'roll_number' => '10']);
        $this->assertDatabaseHas('enrollments', ['student_id' => $other, 'status' => 'Pending']);
        $this->assertSame('ST000001', Student::find($id)->student_code);
        $third = $this->student('ST000003');
        $this->post('/admin/students/'.$third.'/enrollments', array_replace($data, ['roll_mode' => 'Manual', 'roll_number' => '9999']))->assertRedirect();
        $fourth = $this->student('ST000004');
        $this->postJson('/admin/students/'.$fourth.'/enrollments', $data)->assertUnprocessable();
        $this->assertDatabaseHas('identifier_sequences', ['kind' => 'Roll', 'next_number' => 10000]);
    }

    public function test_forged_scope_dates_status_and_teacher_are_denied(): void
    {
        [$id,$data] = $this->setupScope();
        $otherSession = $this->academicSession('2084');
        $this->postJson('/admin/students/'.$id.'/enrollments', array_replace($data, ['session_id' => $otherSession]))->assertNotFound();
        foreach ([['starts_on' => '2026-02-30'], ['starts_on' => '2026-04-13'], ['starts_on' => '2027-04-14'], ['status' => 'Active'], ['student_id' => 99], ['roll_number' => '3']] as $change) {
            $this->postJson('/admin/students/'.$id.'/enrollments', array_replace($data, $change))->assertUnprocessable();
        }
        $this->admin->role = 'Teacher';
        $this->admin->save();
        $this->postJson('/admin/students/'.$id.'/enrollments', $data)->assertForbidden();
        $this->assertDatabaseCount('enrollments', 0);
        $this->assertDatabaseCount('roll_allocations', 0);
    }

    public function test_audit_failure_rolls_back_entry_roll_and_counter(): void
    {
        [$id,$data] = $this->setupScope();
        DB::unprepared("CREATE TRIGGER fail_enrollment_audit BEFORE INSERT ON audit_events FOR EACH ROW BEGIN IF NEW.entity_type='Enrollment' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic enrollment failure';END IF;END");
        try {
            app(EnrollStudent::class)->apply($this->admin->id, 1, $id, $data);
            $this->fail('Expected audit failure');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Synthetic enrollment failure', $e->getMessage());
        }
        $this->assertDatabaseCount('enrollments', 0);
        $this->assertDatabaseCount('roll_allocations', 0);
        $this->assertDatabaseCount('identifier_sequences', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_sectioned_alignment_admission_and_future_activation_guards(): void
    {
        [$id,$data] = $this->setupScope('Active');
        $section = DB::table('sections')->insertGetId(['name' => 'A', 'name_normalized' => 'a']);
        $class = DB::table('classes')->insertGetId(['name' => 'Class 10', 'name_normalized' => 'class 10']);
        $offering = DB::table('class_offerings')->insertGetId(['session_id' => $data['session_id'], 'class_id' => $class, 'section_mode' => 'Sectioned']);
        $cohort = DB::table('cohorts')->insertGetId(['class_offering_id' => $offering, 'section_id' => $section]);
        $this->postJson('/admin/students/'.$id.'/enrollments', array_replace($data, ['cohort_id' => $cohort]))->assertNotFound();
        $data = array_replace($data, ['class_offering_id' => $offering, 'cohort_id' => $cohort, 'starts_on' => '2026-07-03']);
        $this->post('/admin/students/'.$id.'/enrollments', $data)->assertRedirect();
        $entry = Enrollment::sole();
        $this->postJson('/admin/students/'.$id.'/enrollments/'.$entry->id.'/activate', ['confirmation' => 1])->assertUnprocessable();
        $this->assertSame('Pending', $entry->fresh()->status);
        $other = $this->student('ST000002');
        DB::table('students')->where('id', $other)->update(['admission_date' => '2026-09-01']);
        $this->postJson('/admin/students/'.$other.'/enrollments', $data)->assertUnprocessable();
    }

    public function test_competing_connection_cannot_allocate_during_scope_lock(): void
    {
        [$id,$data] = $this->setupScope();
        $c = config('database.connections.academic_testing');
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'], $c['username'], $c['password']);
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM school_profile WHERE id=1 FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        try {
            app(EnrollStudent::class)->apply($this->admin->id, 1, $id, $data);
            $this->fail('Expected lock contention');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            $pdo->rollBack();
        }
        $this->assertDatabaseCount('roll_allocations', 0);
        $this->post('/admin/students/'.$id.'/enrollments', $data)->assertRedirect();
        $other = $this->student('ST000002');
        $this->post('/admin/students/'.$other.'/enrollments', $data)->assertRedirect();
        $this->assertSame(['1', '2'], RollAllocation::orderBy('id')->pluck('roll_number')->all());
    }
}
