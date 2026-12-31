<?php

namespace Tests\Feature;

use App\Models\Mark;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksWorkflowTestCase;

class Ds07BulkTest extends MarksWorkflowTestCase
{
    protected function finalizeRoster(): void
    {
        for ($n = 2; $n <= 37; $n++) {
            $student = $this->student(sprintf('ST%06d', $n));
            DB::table('enrollments')->insert($this->enrollmentRow($this->f['session'], $this->f['offering'], $this->f['cohort'], $student, $this->admin->id) + ['status' => 'Active']);
        }
        foreach (['MATH2', 'SCI2', 'ENG2', 'HIST2'] as $code) {
            $course = $this->subject($this->f['offering'], $code, 'Compulsory');
            DB::table('exam_subjects')->insert($this->examSubjectRow($this->f['class'], $this->f['offering'], $course));
        }
        parent::finalizeRoster();
    }

    public function test_frozen_grid_exact_scope_and_late_failure_reject_the_whole_selection(): void
    {
        $this->assertSame(185, Mark::where('status', 'Pending')->whereNull('author_id')->whereNull('theory_mark')->whereNull('practical_mark')->count());
        $url = $this->marksUrl();
        $data = $this->transition('submit');
        $this->assertCount(37, $data['rows']);
        $data['action'] = 'save';
        unset($data['confirmed']);
        foreach ($data['rows'] as $index => $row) {
            $data['rows'][$index] += ['theory_mark' => '75.00', 'practical_mark' => '25.00', 'theory_absent' => false, 'practical_absent' => false];
        }
        $invalid = $data;
        $invalid['rows'][36]['theory_mark'] = '75.01';
        $this->postJson($url, $invalid)->assertUnprocessable();
        $forged = $data;
        $forged['rows'][36]['mark_id'] = Mark::where('exam_subject_id', '<>', $this->f['examSubject'])->firstOrFail()->id;
        $this->postJson($url, $forged)->assertForbidden();
        $this->assertSame(185, Mark::where('status', 'Pending')->count());
        $this->post($url, $data)->assertRedirect()->assertSessionHasNoErrors();
        $submit = $this->transition('submit');
        $ids = array_column($submit['rows'], 'mark_id');
        $versions = array_column($submit['rows'], 'expected_revision', 'mark_id');
        unset($submit['rows']);
        $form = $submit + ['selected' => $ids, 'versions' => $versions];
        $last = max($ids);
        DB::unprepared("CREATE TRIGGER refuse_last BEFORE UPDATE ON marks FOR EACH ROW BEGIN IF OLD.id=$last THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic late failure'; END IF; END");
        $this->postJson($url, $form)->assertStatus(500);
        DB::unprepared('DROP TRIGGER refuse_last');
        $this->assertSame(37, Mark::where('status', 'Draft')->where('revision', 2)->count());
        $this->assertDatabaseMissing('audit_events', ['action' => 'marks.submitted']);
        $this->assertSame($submit['source_revision'], $this->marksScope()['source_revision']);
        $this->post($url, $form)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(37, Mark::where('status', 'Submitted')->count());
        $this->assertSame(1, DB::table('audit_events')->where('action', 'marks.submitted')->distinct()->count('correlation_id'));
        $this->assertSame(148, Mark::where('status', 'Pending')->count());
    }
}
