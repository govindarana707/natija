<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Examinations\CreateExamination;
use App\Services\Results\GradingRegistry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationDatabaseTestCase;

class ExaminationsTest extends ExaminationDatabaseTestCase
{
    private User $admin;

    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'exam.admin', 'password' => 'synthetic-password', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $session = $this->academicSession();
        [$offering] = $this->scope($session);
        $policy = GradingRegistry::VERSION;
        $this->payload = ['name' => 'First Terminal', 'session_id' => $session, 'type_code' => 'Terminal', 'starts_on' => '2026-07-01', 'ends_on' => '2026-07-15', 'symbol_bs_year' => 2083, 'class_ids' => [$offering], 'grading_version' => $policy];
    }

    public function test_creation_accepts_percentage_and_rejects_unknown_or_legacy_formats(): void
    {
        foreach (['Legacy', 'Percent', 'gpa', null] as $invalid) {
            $this->postJson('/admin/examinations', ['result_system' => $invalid] + $this->payload)
                ->assertUnprocessable()->assertJsonValidationErrors('result_system');
        }
        $this->post('/admin/examinations', ['result_system' => 'Percentage'] + $this->payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Percentage', Examination::sole()->result_system);
    }

    public function test_creation_multi_class_identifier_and_database_listing(): void
    {
        $this->get('/admin/examinations')->assertOk()->assertSee('No examinations match.');
        [$second] = $this->scope($this->payload['session_id'], 'Class 10');
        $this->payload['class_ids'][] = $second;
        $this->post('/admin/examinations', $this->payload)->assertRedirect();
        $exam = Examination::sole();
        $this->assertSame('EXM000001', $exam->code);
        $this->assertSame('Draft', $exam->status);
        $this->assertSame('GPA', $exam->result_system);
        $this->assertSame(2, $exam->examClasses()->count());
        $this->assertSame(2, SchoolProfile::sole()->next_exam);
        $this->get('/admin/examinations?search=EXM000001&status=Draft&class_id='.$second)->assertOk()->assertSee('1 matching / 1 examinations')->assertSee('First Terminal');
        $this->get('/admin/examinations/'.$exam->id.'?tab=classes')->assertOk()->assertSee('Class 10')->assertSee('Draft');
        $this->postJson('/admin/examinations', array_replace($this->payload, ['name' => ' FIRST   TERMINAL ']))->assertUnprocessable();
        $this->assertSame(2, SchoolProfile::sole()->next_exam);
        $this->post('/admin/examinations', array_replace($this->payload, ['name' => 'Second Terminal']))->assertRedirect();
        $this->assertDatabaseHas('examinations', ['code' => 'EXM000002']);
        $this->assertDatabaseCount('audit_events', 2);
        $this->getJson('/admin/examinations?status=Published')->assertUnprocessable();
        $this->get('/admin/examinations?page=999')->assertNotFound();
    }

    public function test_validation_scope_and_policy_fail_closed(): void
    {
        foreach ([['type_code' => 'Other'], ['type_code' => 'terminal'], ['status' => 'Completed'], ['code' => 'EXM999999'], ['name' => ['bad']], ['ends_on' => '2026-06-01'], ['starts_on' => '2026-02-30'], ['symbol_bs_year' => '2083 BS'], ['class_ids' => [$this->payload['class_ids'][0], $this->payload['class_ids'][0]]]] as $bad) {
            $this->postJson('/admin/examinations', array_replace($this->payload, $bad))->assertUnprocessable();
        }
        $other = $this->academicSession('2084');
        [$wrong] = $this->scope($other, 'Class 11');
        $this->postJson('/admin/examinations', array_replace($this->payload, ['class_ids' => [$wrong]]))->assertUnprocessable();
        $this->payload['grading_version'] = 'unsupported';
        $this->postJson('/admin/examinations', $this->payload)->assertUnprocessable();
        $this->assertDatabaseCount('examinations', 0);
        $this->assertDatabaseHas('school_profile', ['next_exam' => 1]);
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
        $this->assertDatabaseHas('school_profile', ['next_exam' => 1]);
        DB::unprepared('DROP TRIGGER reject_exam_audit');
        SchoolProfile::whereKey(1)->update(['next_exam' => 1000000]);
        $this->postJson('/admin/examinations', $this->payload)->assertUnprocessable();
    }

    public function test_role_and_session_boundaries_and_environment_restrictions(): void
    {
        $this->post('/admin/examinations', $this->payload)->assertRedirect();
        $exam = Examination::sole();
        $teacher = CombinedTeacherFixtures::create(['teacher_code' => 'TCH0001']);
        $this->actingAs($teacher->user);
        $this->get('/admin/examinations')->assertForbidden();
        $this->get('/admin/examinations/'.$exam->id)->assertForbidden();
        $this->postJson('/admin/examinations', $this->payload)->assertForbidden();
        $this->actingAs($this->admin);
        $this->withSession(['staff_auth_version' => 2])->get('/admin/examinations')->assertRedirect(route('preview.login'));
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->get('/admin/examinations')->assertNotFound();
        $this->get('/admin/exam-types')->assertNotFound();
    }

    public function test_identifier_lock_contention_and_stale_counter_protection(): void
    {
        $config = config('database.connections.academic_testing');
        config(['database.connections.exam_contender' => $config]);
        $other = DB::connection('exam_contender');
        $other->statement('SET SESSION innodb_lock_wait_timeout=1');
        DB::beginTransaction();
        DB::table('school_profile')->where('id', 1)->lockForUpdate()->first();
        try {
            $other->transaction(fn () => $other->table('school_profile')->where('id', 1)->lockForUpdate()->first());
            $this->fail('Concurrent allocation must wait');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            DB::rollBack();
            DB::purge('exam_contender');
        }
        $this->post('/admin/examinations', $this->payload)->assertRedirect();
        try {
            SchoolProfile::whereKey(1)->update(['next_exam' => 1]);
            $this->fail('Counter regression must be rejected');
        } catch (QueryException $e) {
            $this->assertSame(1644, $e->errorInfo[1]);
        }
        $this->assertDatabaseHas('school_profile', ['next_exam' => 2]);
        $this->assertDatabaseCount('examinations', 1);
    }

    public function test_listing_overview_uses_academic_context_and_restores_creation_input(): void
    {
        $this->post('/admin/examinations', $this->payload)->assertRedirect();
        $this->post('/admin/examinations', ['name' => 'Second Terminal', 'result_system' => 'Percentage'] + $this->payload)->assertRedirect();
        $first = Examination::where('name', 'First Terminal')->firstOrFail();
        $second = Examination::where('name', 'Second Terminal')->firstOrFail();
        DB::table('examinations')->where('id', $first->id)->update(['status' => 'Scheduled']);
        DB::table('examinations')->where('id', $second->id)->update(['status' => 'Completed']);

        $otherSession = $this->academicSession('2084');
        [$otherClass] = $this->scope($otherSession, 'Class 11');
        $this->post('/admin/examinations', array_replace($this->payload, [
            'name' => 'Other Session Exam', 'session_id' => $otherSession, 'class_ids' => [$otherClass],
        ]))->assertRedirect();

        $this->get('/admin/examinations?session_id='.$this->payload['session_id'].'&status=Scheduled')
            ->assertOk()->assertViewHas('overview', ['total' => 2, 'scheduled' => 1, 'completed' => 1])
            ->assertSee('Result system')->assertSee('GPA')->assertDontSee('Other Session Exam');
        $this->get('/admin/examinations?session_id='.$this->payload['session_id'])
            ->assertOk()->assertSee('Percentage');

        $this->from('/admin/examinations')->post('/admin/examinations', array_replace($this->payload, [
            'name' => 'Remember This', 'ends_on' => '2026-06-01',
        ]))->assertRedirect('/admin/examinations')->assertSessionHasErrors('ends_on')
            ->assertSessionHasInput('name', 'Remember This');
        $this->get('/admin/examinations')->assertOk()
            ->assertSee('data-open-on-load="true"', false)
            ->assertSee('value="Remember This"', false);
    }
}
