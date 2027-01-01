<?php

namespace Tests\Feature;

use App\Models\ExamClass;
use App\Models\Mark;
use App\Models\StudentResult;
use App\Services\Results\ResultProcessingService;
use App\Services\Teachers\AssignmentMarksReadiness;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ResultWorkflowTestCase;

class ResultsTest extends ResultWorkflowTestCase
{
    public function test_verified_all_section_results_exact_values_shared_ranks_and_idempotent_runs(): void
    {
        $this->prepareResultSource();
        $this->get('/admin/results')->assertOk()->assertSee('id="review"', false)->assertSee('id="merit"', false)->assertDontSee('Publish Preview');
        $this->get('/admin/marks-entry')->assertOk();
        $url = '/admin/results?exam_id='.$this->f['exam'].'&exam_class_id='.$this->f['class'];
        $this->get($url)->assertOk()->assertSee('Move the examination to Processing')
            ->assertSee('Result Processing')->assertSee('Merit List')->assertDontSee('Result Lookup Key Maintenance')
            ->assertDontSee('Processing Preview')->assertDontSee('Merit Preview')->assertDontSee('Sample data')
            ->assertDontSee('name="request_key"', false)->assertViewHas('sectionLabels', $this->resultCohorts);
        $this->get('/admin/settings')->assertOk()->assertSee('Result Lookup Key Maintenance')->assertSee(route('admin.lookup-keys'));
        $this->get($url.'&section_label=Unlisted')->assertNotFound();
        $this->postJson('/admin/results/process', $this->resultPayload())->assertConflict();
        $this->openProcessing();
        $data = $this->resultPayload();
        $this->get($url)->assertOk()->assertSee('Process class results')->assertSee('name="request_key"', false)
            ->assertDontSee('Verify Class Results')->assertViewHas('summary', fn ($summary) => $summary['students'] === 4
                && $summary['verified'] === 8 && $summary['expected'] === 8 && $summary['action'] === 'process');
        $this->post('/admin/results/process', $data + ['return_section' => 'A'])->assertRedirectContains('section_label=A');
        $class = ExamClass::findOrFail($this->f['class']);
        $this->assertSame('Processed', $class->result_state);
        $this->assertSame(3, $class->studentResults()->whereNotNull('rank_number')->count());
        $this->assertNull($class->verified_at);
        try {
            $first = Mark::where('exam_class_id', $class->id)->firstOrFail();
            app(AssignmentMarksReadiness::class)->check($first->class_id, $first->section_label, $first->examSubject->subject_id, true);
            $this->fail('A processed class blocks assignment retirement');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertDatabaseCount('student_results', 4);
        $this->assertSame(8, StudentResult::all()->sum(fn ($row) => count($row->document()['subjects'])));
        $students = StudentResult::all()->keyBy(fn ($r) => $r->document()['identity']['student_code']);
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
        $this->assertNotSame($students['ST000002']->document()['identity']['section'], $students['ST000003']->document()['identity']['section']);
        $this->assertSame(32, strlen($students['ST000002']->getAttribute('comparability_signature')));
        $revision = $this->examRevision();
        $this->post('/admin/results/process', $data)->assertRedirect();
        $this->assertSame($revision, $this->examRevision());
        $this->post('/admin/results/process', $this->resultPayload(['request_key' => '00000000-0000-4000-8000-000000000002']))->assertRedirect();
        $this->assertSame(1, (int) ExamClass::find($this->f['class'])->result_generation);
        $this->assertSame(1, (int) DB::table('exam_classes')->where('id', $this->f['class'])->value('result_generation'));
        $url = '/admin/results?exam_id='.$this->f['exam'].'&exam_class_id='.$this->f['class'].'&result_generation='.$class->result_generation;
        $this->get($url)->assertOk()->assertSee('170.00')->assertSee('3.92')->assertSee('Verify Class Results')->assertDontSee('Publish Preview')
            ->assertDontSee('name="backup_reference"', false)->assertDontSee('name="request_key"', false)
            ->assertViewHas('summary', fn ($summary) => $summary['pass'] === 3 && $summary['ng'] === 1);
        $this->get($url.'&section_label='.$this->resultCohorts[1])->assertOk()->assertViewHas('merit', fn ($rows) => $rows->pluck('rank_number')->all() === [1, 3]);
        $this->assertSame(0, ExamClass::whereNotNull('published_at')->count());
    }

    public function test_sectionless_scope_and_cross_exam_selection_have_no_stale_controls(): void
    {
        $url = '/admin/results?exam_id='.$this->f['exam'].'&exam_class_id='.$this->f['class'];
        $this->get($url)->assertOk()->assertSee('Complete and lock the examination subjects.')->assertSee('No results or merit list')
            ->assertSee('data-result-sections hidden', false)->assertDontSee('name="request_key"', false)
            ->assertViewHas('sectionLabels', []);
        $this->prepareResultSource();
        $this->get($url)->assertOk()->assertViewHas('sectionLabels', []);
        $this->get('/admin/results?exam_id='.$this->f['exam'].'&exam_class_id='.DB::table('exam_classes')->min('id'))->assertNotFound();
    }

    public function test_missing_verification_blocks_processing_even_when_filtering_by_section(): void
    {
        $this->prepareResultSource(false);
        $url = '/admin/results?exam_id='.$this->f['exam'].'&exam_class_id='.$this->f['class'].'&section_label=A';
        $this->get($url)->assertOk()->assertSee('Verify all marks for this class')->assertDontSee('name="request_key"', false)
            ->assertViewHas('summary', fn ($summary) => $summary['students'] === 2 && $summary['expected'] === 8
                && $summary['verified'] === 6 && $summary['pass'] === null && $summary['action'] === null);
    }

    public function test_processing_audit_rollback_and_exam_lock_contention_leave_no_partial_outputs(): void
    {
        $this->prepareResultSource();
        $this->openProcessing();
        $data = $this->resultPayload();
        DB::unprepared("CREATE TRIGGER reject_processing_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic result audit failure'");
        $this->postJson('/admin/results/process', $data)->assertStatus(500);
        $this->assertSame(0, (int) ExamClass::find($this->f['class'])->result_generation);
        $this->assertDatabaseCount('student_results', 0);
        $this->assertFalse(DB::table('student_results')->whereNotNull('document_snapshot')->exists());
        $this->assertSame(0, (int) DB::table('exam_classes')->where('id', $this->f['class'])->value('result_generation'));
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
        $this->assertSame(0, (int) ExamClass::find($this->f['class'])->result_generation);
        $this->post('/admin/results/process', $data)->assertRedirect();
        foreach (['total', 'document'] as $field) {
            try {
                StudentResult::query()->first()->forceFill($field === 'total' ? ['percentage_display' => '0.00'] : ['document_snapshot' => ['subjects' => []]])->save();
                $this->fail('Expected sealed output immutability');
            } catch (QueryException $e) {
                $this->assertStringContainsString('immutable', $e->getMessage());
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
        $this->assertSame(0, (int) ExamClass::find($this->f['class'])->result_generation);
        $this->app['env'] = 'production';
        $this->get('/admin/results')->assertForbidden();
    }
}
