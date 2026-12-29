<?php

namespace Tests\Feature;

use App\Models\ResultRun;
use App\Models\StudentResult;
use App\Models\SubjectResult;
use App\Services\Results\ResultProcessingService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ResultWorkflowTestCase;

class ResultsTest extends ResultWorkflowTestCase
{
    public function test_verified_all_section_results_exact_values_shared_ranks_and_idempotent_runs(): void
    {
        $this->prepareResultSource();
        $this->get('/admin/results')->assertOk()->assertSee('id="review"', false)->assertSee('id="merit"', false)->assertDontSee('Publish Preview');
        $this->get('/admin/marks-entry')->assertOk();
        $this->postJson('/admin/results/process', $this->resultPayload())->assertConflict();
        $this->openProcessing();
        $data = $this->resultPayload();
        $this->post('/admin/results/process', $data)->assertRedirect();
        $run = ResultRun::sole();
        $this->assertSame('Complete', $run->status);
        $this->assertTrue($run->rank_ready);
        $this->assertNull($run->verified_at);
        $this->assertDatabaseCount('student_results', 4);
        $this->assertDatabaseCount('subject_results', 8);
        $students = StudentResult::all()->keyBy(fn ($r) => $r->identity_snapshot['student_code']);
        foreach (['ST000002', 'ST000003'] as $code) {
            $this->assertSame('170.00', $students[$code]->obtained_total);
            $this->assertSame('85.00', $students[$code]->percentage_display);
            $this->assertSame('3.92', $students[$code]->gpa_display);
            $this->assertSame(1, $students[$code]->rank_number);
        }
        $this->assertSame('NG', $students['ST000004']->result_status);
        $this->assertSame('67.00', $students['ST000004']->percentage_display);
        $this->assertNull($students['ST000004']->gpa_display);
        $this->assertNull($students['ST000004']->rank_number);
        $this->assertSame('3.12', $students['ST000005']->gpa_display);
        $this->assertSame(3, $students['ST000005']->rank_number);
        $this->assertNotSame($students['ST000002']->identity_snapshot['section'], $students['ST000003']->identity_snapshot['section']);
        $this->assertSame(32, strlen($students['ST000002']->getAttribute('comparability_signature')));
        $revision = $this->examRevision();
        $this->post('/admin/results/process', $data)->assertRedirect();
        $this->assertSame($revision, $this->examRevision());
        $this->post('/admin/results/process', $this->resultPayload(['request_key' => '00000000-0000-4000-8000-000000000002']))->assertRedirect();
        $this->assertDatabaseCount('result_runs', 1);
        $this->assertSame(1, (int) DB::table('exam_classes')->where('id', $this->f['class'])->value('last_run_number'));
        $url = '/admin/results?exam_id='.$this->f['exam'].'&exam_class_id='.$this->f['class'].'&run_id='.$run->id;
        $this->get($url)->assertOk()->assertSee('170.00')->assertSee('3.92')->assertSee('Verify Result Run')->assertDontSee('Publish Preview');
        $this->get($url.'&section_label='.$this->resultCohorts[1])->assertOk()->assertViewHas('merit', fn ($rows) => $rows->pluck('rank_number')->all() === [1, 3]);
        $this->assertDatabaseCount('publications', 0);
    }

    public function test_processing_audit_rollback_and_exam_lock_contention_leave_no_partial_outputs(): void
    {
        $this->prepareResultSource();
        $this->openProcessing();
        $data = $this->resultPayload();
        DB::unprepared("CREATE TRIGGER reject_processing_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic result audit failure'");
        $this->postJson('/admin/results/process', $data)->assertStatus(500);
        $this->assertDatabaseCount('result_runs', 0);
        $this->assertDatabaseCount('student_results', 0);
        $this->assertDatabaseCount('subject_results', 0);
        $this->assertSame(0, (int) DB::table('exam_classes')->where('id', $this->f['class'])->value('last_run_number'));
        DB::unprepared('DROP TRIGGER reject_processing_audit');
        $c = config('database.connections.academic_testing');
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'], $c['username'], $c['password']);
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM examinations WHERE id='.(int) $this->f['exam'].' FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        try {
            app(ResultProcessingService::class)->process($this->admin->id, 1, $this->f['exam'], $this->f['class'], $data);
            $this->fail('Expected exam contention');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            $pdo->rollBack();
        }
        $this->assertDatabaseCount('result_runs', 0);
        $this->post('/admin/results/process', $data)->assertRedirect();
        foreach ([StudentResult::class, SubjectResult::class] as $model) {
            try {
                $model::query()->first()->forceFill($model === StudentResult::class ? ['percentage_display' => '0.00'] : ['subject_obtained' => '0.00'])->save();
                $this->fail('Expected sealed output immutability');
            } catch (QueryException $e) {
                $this->assertStringContainsString('sealed', $e->getMessage());
            }
        }
    }

    public function test_role_scope_versions_and_partial_class_parameters_cannot_bypass_processing(): void
    {
        $this->prepareResultSource();
        $this->openProcessing();
        $this->postJson('/admin/results/process', $this->resultPayload(['section_label' => $this->resultCohorts[0]]))->assertUnprocessable();
        $this->postJson('/admin/results/process', $this->resultPayload(['source_revision' => 999]))->assertConflict();
        $this->postJson('/admin/results/process', $this->resultPayload(['exam_class_id' => 999]))->assertNotFound();
        $this->postJson('/admin/results/process', $this->resultPayload(['rank_number' => 1]))->assertUnprocessable();
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->get('/admin/results')->assertForbidden();
        $this->postJson('/admin/results/process', $this->resultPayload())->assertForbidden();
        $this->assertDatabaseCount('result_runs', 0);
        $this->app['env'] = 'production';
        $this->get('/admin/results')->assertForbidden();
    }
}
