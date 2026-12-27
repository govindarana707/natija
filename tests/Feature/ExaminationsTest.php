<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Models\IdentifierSequence;
use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Examinations\CreateExamination;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExaminationDatabaseTestCase;

class ExaminationsTest extends ExaminationDatabaseTestCase
{
    private User $admin;

    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->migrateFile('2026_12_22_000600_create_exam_configuration_and_schedules.php');
        foreach (['2026_12_22_000700_create_exam_roster_and_symbols.php', '2026_12_22_000800_create_grading_bands.php', '2026_12_22_000900_create_marks_batches_and_entries.php', '2026_12_22_001000_create_marks_submissions_and_snapshots.php', '2026_12_22_001100_create_result_runs.php', '2026_12_22_001200_create_student_and_subject_results.php', '2026_12_22_001300_create_publications_and_current_pointer.php'] as $migration) {
            $this->migrateFile($migration);
        }
        $this->migrateFile('2026_12_22_001600_create_audit_events.php');
        $this->migrateFile('2026_12_23_000100_add_temporary_password_expiry_to_users.php');
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'exam.admin', 'password' => 'synthetic-password', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $session = $this->academicSession();
        [$offering] = $this->scope($session);
        $type = DB::table('exam_types')->insertGetId(['name' => 'Terminal', 'name_normalized' => 'terminal']);
        $policy = $this->policy();
        DB::table('grading_policies')->where('id', $policy)->update(['status' => 'Active', 'approved_by' => $this->admin->id, 'approved_at' => now()]);
        $this->payload = ['name' => 'First Terminal', 'session_id' => $session, 'exam_type_id' => $type, 'starts_on' => '2026-07-01', 'ends_on' => '2026-07-15', 'symbol_bs_year' => 2083, 'class_offering_ids' => [$offering], 'grading_policy_id' => $policy];
    }

    public function test_creation_multi_class_identifier_and_database_listing(): void
    {
        $this->get('/admin/examinations')->assertOk()->assertSee('No examinations match.');
        [$second] = $this->scope($this->payload['session_id'], 'Class 10');
        $this->payload['class_offering_ids'][] = $second;
        $this->post('/admin/examinations', $this->payload)->assertRedirect();
        $exam = Examination::sole();
        $this->assertSame('EXM000001', $exam->code);
        $this->assertSame('Draft', $exam->status);
        $this->assertSame(2, $exam->examClasses()->count());
        $this->assertSame(2, IdentifierSequence::sole()->next_number);
        $this->get('/admin/examinations?search=EXM000001&status=Draft&class_id='.DB::table('class_offerings')->where('id', $second)->value('class_id'))->assertOk()->assertSee('1 matching / 1 examinations')->assertSee('First Terminal');
        $this->get('/admin/examinations/'.$exam->id)->assertOk()->assertSee('Class 10')->assertSee('Draft');
        $this->postJson('/admin/examinations', array_replace($this->payload, ['name' => ' FIRST   TERMINAL ']))->assertUnprocessable();
        $this->assertSame(2, IdentifierSequence::sole()->next_number);
        $this->post('/admin/examinations', array_replace($this->payload, ['name' => 'Second Terminal']))->assertRedirect();
        $this->assertDatabaseHas('examinations', ['code' => 'EXM000002']);
        $this->assertDatabaseCount('audit_events', 2);
        $this->getJson('/admin/examinations?status=Published')->assertUnprocessable();
        $this->get('/admin/examinations?page=999')->assertNotFound();
    }

    public function test_validation_scope_and_policy_fail_closed(): void
    {
        foreach ([['status' => 'Completed'], ['code' => 'EXM999999'], ['name' => ['bad']], ['ends_on' => '2026-06-01'], ['starts_on' => '2026-02-30'], ['symbol_bs_year' => '2083 BS'], ['class_offering_ids' => [$this->payload['class_offering_ids'][0], $this->payload['class_offering_ids'][0]]]] as $bad) {
            $this->postJson('/admin/examinations', array_replace($this->payload, $bad))->assertUnprocessable();
        }
        $other = $this->academicSession('2084');
        [$wrong] = $this->scope($other, 'Class 11');
        $this->postJson('/admin/examinations', array_replace($this->payload, ['class_offering_ids' => [$wrong]]))->assertUnprocessable();
        DB::table('grading_policies')->where('id', $this->payload['grading_policy_id'])->update(['approved_by' => null, 'approved_at' => null]);
        $this->postJson('/admin/examinations', $this->payload)->assertUnprocessable();
        $this->assertDatabaseCount('examinations', 0);
        $this->assertDatabaseCount('identifier_sequences', 0);
    }

    public function test_atomic_audit_and_exhaustion(): void
    {
        DB::unprepared("CREATE TRIGGER reject_exam_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic exam audit failure'");
        try {
            app(CreateExamination::class)->create($this->admin->id, 1, $this->payload);
            $this->fail('Expected rollback');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Synthetic exam audit failure', $e->getMessage());
        }
        $this->assertDatabaseCount('examinations', 0);
        $this->assertDatabaseCount('exam_classes', 0);
        $this->assertDatabaseCount('identifier_sequences', 0);
        DB::unprepared('DROP TRIGGER reject_exam_audit');
        IdentifierSequence::forceCreate(['kind' => 'Examination', 'scope_key' => 'global', 'next_number' => 1000000]);
        $this->postJson('/admin/examinations', $this->payload)->assertUnprocessable();
    }

    public function test_role_and_session_boundaries_and_environment_restrictions(): void
    {
        $this->post('/admin/examinations', $this->payload)->assertRedirect();
        $exam = Examination::sole();
        $this->admin->role = 'Teacher';
        $this->admin->save();
        $this->get('/admin/examinations')->assertForbidden();
        $this->get('/admin/examinations/'.$exam->id)->assertForbidden();
        $this->postJson('/admin/examinations', $this->payload)->assertForbidden();
        $this->admin->role = 'Admin';
        $this->admin->save();
        $this->withSession(['staff_auth_version' => 2])->get('/admin/examinations')->assertRedirect(route('preview.login'));
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->get('/admin/examinations')->assertNotFound();
        $this->get('/admin/exam-types')->assertNotFound();
    }

    public function test_identifier_lock_contention_and_stale_counter_protection(): void
    {
        IdentifierSequence::forceCreate(['kind' => 'Examination', 'scope_key' => 'global', 'next_number' => 1]);
        $config = config('database.connections.academic_testing');
        config(['database.connections.exam_contender' => $config]);
        $other = DB::connection('exam_contender');
        $other->statement('SET SESSION innodb_lock_wait_timeout=1');
        DB::beginTransaction();
        DB::table('identifier_sequences')->where('kind', 'Examination')->lockForUpdate()->first();
        try {
            $other->transaction(fn () => $other->table('identifier_sequences')->where('kind', 'Examination')->lockForUpdate()->first());
            $this->fail('Concurrent allocation must wait');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            DB::rollBack();
            DB::purge('exam_contender');
        }
        $this->post('/admin/examinations', $this->payload)->assertRedirect();
        IdentifierSequence::query()->update(['next_number' => 1]);
        $this->postJson('/admin/examinations', array_replace($this->payload, ['name' => 'Another']))->assertUnprocessable();
        $this->assertDatabaseCount('examinations', 1);
    }
}
