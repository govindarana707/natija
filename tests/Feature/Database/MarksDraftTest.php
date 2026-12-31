<?php

namespace Tests\Feature\Database;

use App\Models\Mark;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MarksWorkflowTestCase;

class MarksDraftTest extends MarksWorkflowTestCase
{
    public function test_mark_identity_scope_and_initial_pending_state_are_enforced(): void
    {
        $mark = Mark::sole();
        $row = DB::table('marks')->where('id', $mark->id);
        $this->assertSame($this->f['examSubject'], $mark->examSubject->id);
        $this->assertSame($this->f['class'], $mark->examClass->id);
        $this->assertSame($this->f['student'], $mark->participant->student_id);
        $this->assertSame('Pending', $mark->status);
        $this->assertSame(1, $mark->revision);
        $this->assertNull($mark->theory_mark);
        $this->assertNull($mark->author_id);
        foreach (['participant_id' => 999, 'exam_subject_id' => 999, 'exam_class_id' => 999, 'section_label' => 'A', 'class_id' => 999, 'revision' => 3] as $column => $bad) {
            $this->rejected(fn () => $row->update([$column => $bad] + ['revision' => 2]), 1644, 'Mark identity');
        }
        $this->rejected(fn () => $row->insert($mark->only(['participant_id', 'exam_class_id', 'class_id', 'exam_subject_id', 'section_label'])), 1644, 'Only Included');
        $this->rejected(fn () => $row->delete(), 1644, 'Frozen marks');
        $this->assertFalse(Schema::hasTable('marks_batches'));
        $this->assertFalse(Schema::hasTable('participant_subjects'));
        $this->populatedRollbackRefused();
        $this->assertDatabaseCount('marks', 1);
    }

    public function test_exact_components_do_not_conflate_missing_zero_and_absence(): void
    {
        foreach ([['theory_mark' => '-0.01'], ['theory_mark' => '75.01'], ['practical_mark' => '25.01'], ['theory_mark' => '1.00', 'theory_absent' => true]] as $invalid) {
            $this->postJson($this->marksUrl(), $this->draft($invalid))->assertUnprocessable();
            $this->assertSame(1, Mark::sole()->revision);
        }
        $this->post($this->marksUrl(), $this->draft(['theory_mark' => '0.00', 'practical_mark' => null, 'practical_absent' => true]))->assertRedirect()->assertSessionHasNoErrors();
        $mark = Mark::sole();
        $this->assertSame('0.00', $mark->theory_mark);
        $this->assertFalse($mark->theory_absent);
        $this->assertNull($mark->practical_mark);
        $this->assertTrue($mark->practical_absent);
        $this->assertSame($this->admin->id, $mark->author_id);
        $this->assertSame(2, $mark->revision);
        $this->assertNotNull($mark->audit_id);
        $this->assertFalse($mark->isFillable('author_id'));
        $this->rejected(fn () => DB::table('marks')->update(['author_id' => null, 'revision' => 3]), 1644, 'original authorship');
        $this->assertSame($this->admin->id, $mark->fresh()->author_id);
    }
}
