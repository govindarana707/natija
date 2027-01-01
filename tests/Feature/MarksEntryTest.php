<?php

namespace Tests\Feature;

use App\Models\Mark;
use App\Services\Marks\MarksEntryService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksWorkflowTestCase;

class MarksEntryTest extends MarksWorkflowTestCase
{
    public function test_real_roster_zero_missing_absence_and_noop_revision_behavior(): void
    {
        $this->get('/admin/marks-entry')->assertOk()->assertSee('Examination')
            ->assertSee('Marks overview')->assertSee('View Marks')->assertSee('0 / 1 verified')
            ->assertDontSee('id="marks-section"', false)->assertDontSee('<th scope="col">Section</th>', false)
            ->assertViewHas('overview', fn ($page) => $page->total() === 1
                && $page->first()->student_count === 1 && (int) $page->first()->entered_count === 0);
        $this->get('/admin/marks-entry?exam_subject_id='.$this->f['examSubject'])
            ->assertOk()->assertSee('Synthetic Student')->assertSee('Save Draft')
            ->assertSee('modal-dialog-scrollable')->assertSee('data-open-roster', false)
            ->assertDontSee('id="marks-section"', false)->assertDontSee('<th>Section</th>', false)
            ->assertViewHas('sectionLabel', '');
        $this->get($this->selectedMarksUrl())->assertOk()->assertSee('Synthetic Student')->assertSee('Save Draft')->assertDontSee('2010-01-01')->assertDontSee('Synthetic Guardian');
        $this->post($this->marksUrl(), $this->draft())->assertRedirect();
        $entry = Mark::sole();
        $batch = Mark::sole();
        $this->assertSame('0.00', $entry->theory_mark);
        $this->assertNull($entry->practical_mark);
        $this->assertFalse($entry->theory_absent);
        $this->assertSame('Draft', $batch->status);
        $this->assertSame(2, $batch->revision);
        $this->get($this->selectedMarksUrl())->assertOk()->assertSee('0 / 1 complete');
        $this->post($this->marksUrl(), $this->draft())->assertRedirect();
        $this->assertSame(2, $batch->fresh()->revision);
        $this->post($this->marksUrl(), $this->draft(['theory_mark' => null, 'theory_absent' => true, 'practical_mark' => '25.00']))->assertRedirect();
        $this->assertTrue($entry->fresh()->theory_absent);
        $this->assertNull($entry->fresh()->theory_mark);
        $this->get($this->selectedMarksUrl())->assertOk()->assertSee('1 / 1 complete');
        $this->get('/admin/marks-entry?exam_id='.$this->f['exam'].'&class_id='.$this->f['offering'])
            ->assertOk()->assertViewHas('overview', fn ($page) => (int) $page->first()->entered_count === 1
                && (int) $page->first()->verified_count === 0);
    }

    public function test_overview_filters_and_authorized_modal_share_the_live_scope(): void
    {
        $filter = ['exam_id' => $this->f['exam'], 'class_id' => $this->f['offering'], 'subject_id' => $this->f['subject']];
        $this->get(route('admin.marks-entry', $filter))->assertOk()
            ->assertViewHas('overview', fn ($page) => $page->total() === 1 && $page->perPage() === 10)
            ->assertDontSee('Synthetic Student');
        $this->get(route('admin.marks-entry', array_replace($filter, ['subject_id' => 999999])))
            ->assertOk()->assertViewHas('overview', fn ($page) => $page->isEmpty());

        $headers = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->get($this->selectedMarksUrl(), $headers)->assertOk()->assertViewIs('admin.partials.marks-roster')
            ->assertSee('Synthetic Student')->assertSee('Export Excel')->assertSee('Export Marks (XLSX)')
            ->assertSee('data-roster-subject', false)->assertSee('id="marks-roster-title"', false)
            ->assertSee('class="modal-footer', false)->assertSee('form="live-marks-form"', false)
            ->assertSee('data-live-marks-form', false)->assertSee('Save Draft')
            ->assertSee('data-marks-component="theory"', false)->assertSee('data-marks-component="practical"', false)
            ->assertSee('rows[0][theory_mark]', false)->assertSee('rows[0][practical_absent]', false)
            ->assertDontSee('id="marks-heading"', false)
            ->assertSee('Upload and Validate')->assertDontSee('data-marks-overview', false);
        $this->get($this->selectedMarksUrl().'&class_id=999999', $headers)->assertForbidden();
        $this->get('/admin/marks-entry?exam_subject_id='.$this->f['examSubject'].'&section_label=Other', $headers)
            ->assertForbidden();
    }

    public function test_precision_scope_and_component_tampering_are_rejected(): void
    {
        foreach (['-0.01', '75.01', '1.001', '1e2', 'NaN'] as $bad) {
            $this->postJson($this->marksUrl(), $this->draft(['theory_mark' => $bad]))->assertUnprocessable();
        }
        $this->postJson($this->marksUrl(), $this->draft(['theory_absent' => true]))->assertUnprocessable();
        $this->postJson($this->marksUrl(), $this->draft([], ['status' => 'Verified']))->assertUnprocessable();
        $this->postJson($this->marksUrl(), $this->draft(['mark_id' => 999]))->assertForbidden();
        $this->postJson($this->marksUrl(), $this->draft([], ['class_id' => 999]))->assertForbidden();
        $this->postJson($this->marksUrl(), $this->draft([], ['roster_revision' => 999]))->assertConflict();
        $data = $this->draft();
        $data['rows'][] = $data['rows'][0];
        $this->postJson($this->marksUrl(), $data)->assertUnprocessable();
        DB::table('exam_subjects')->where('id', $this->f['examSubject'])->update(['theory_max' => null, 'theory_pass' => null]);
        $this->postJson($this->marksUrl(), $this->draft())->assertUnprocessable();
        $this->post($this->marksUrl(), $this->draft(['theory_mark' => null, 'practical_mark' => '25.00']))->assertRedirect();
        $this->assertNull(Mark::sole()->theory_mark);
    }

    public function test_audit_rollback_and_batch_lock_preserve_rows_and_source_revisions(): void
    {
        $source = DB::table('exam_classes')->where('id', $this->f['class'])->value('source_revision');
        DB::unprepared("CREATE TRIGGER reject_marks_draft_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic draft audit failure'");
        $this->postJson($this->marksUrl(), $this->draft())->assertStatus(500);
        $this->assertSame('Pending', Mark::sole()->status);
        $this->assertNull(Mark::sole()->author_id);
        $this->assertSame('Pending', Mark::sole()->status);
        $this->assertNull(Mark::sole()->author_id);
        $this->assertSame($source, DB::table('exam_classes')->where('id', $this->f['class'])->value('source_revision'));
        DB::unprepared('DROP TRIGGER reject_marks_draft_audit');
        $this->post($this->marksUrl(), $this->draft())->assertRedirect();
        $c = config('database.connections.academic_testing');
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'], $c['username'], $c['password']);
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM marks FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        $stale = $this->draft(['theory_mark' => '1.00']);
        try {
            app(MarksEntryService::class)->save($this->admin->id, 1, $stale);
            $this->fail('Expected batch contention');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            $pdo->rollBack();
        }
        $this->assertSame('0.00', Mark::sole()->theory_mark);
        $this->post($this->marksUrl(), $stale)->assertRedirect();
        $this->postJson($this->marksUrl(), $stale)->assertConflict();
        $this->postJson($this->marksUrl(), $this->draft(['expected_revision' => 999]))->assertConflict();
    }
}
