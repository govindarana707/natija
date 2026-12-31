<?php

namespace Tests\Feature\Database;

use App\Models\Mark;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksWorkflowTestCase;

class MarksSubmissionsTest extends MarksWorkflowTestCase
{
    private function submit(): Mark
    {
        $this->post($this->marksUrl(), $this->draft(['theory_mark' => '35.00', 'practical_mark' => '22.00']))->assertRedirect()->assertSessionHasNoErrors();
        $this->post($this->marksUrl(), $this->transition('submit'))->assertRedirect()->assertSessionHasNoErrors();

        return Mark::sole();
    }

    public function test_submitted_scope_and_revision_cannot_be_replayed_or_forged(): void
    {
        $mark = $this->submit();
        $this->assertSame('Submitted', $mark->status);
        $this->assertSame($this->admin->id, $mark->submitter->id);
        $this->assertNotNull($mark->submitted_at);
        $this->assertNull($mark->reviewed_at);
        $this->postJson($this->marksUrl(), $this->transition('submit'))->assertConflict();
        $this->postJson($this->marksUrl(), $this->transition('verify', ['rows' => [['mark_id' => $mark->id, 'expected_revision' => 1]]]))->assertConflict();
        $this->assertSame($mark->revision, $mark->fresh()->revision);
        $this->assertSame($mark->audit_id, $mark->fresh()->audit_id);
    }

    public function test_review_requires_new_audit_and_cannot_edit_locked_scores(): void
    {
        $mark = $this->submit();
        foreach ([['status' => 'Verified'], ['theory_mark' => '0.00'], ['practical_absent' => 1], ['submitted_by' => 999999]] as $forged) {
            $this->rejected(fn () => DB::table('marks')->update($forged + ['revision' => $mark->revision + 1]), 1644, 'Invalid or unaudited mark transition');
        }
        $this->assertSame('35.00', $mark->fresh()->theory_mark);
        $this->assertSame('22.00', $mark->fresh()->practical_mark);
        $this->assertNull($mark->reviewer);
        $this->assertNull($mark->review_reason);
        $this->assertSame($this->admin->id, $mark->author_id);
    }

    public function test_review_once_with_immutable_evidence_and_historical_authorship(): void
    {
        $sent = $this->submit();
        $review = $this->transition('verify');
        $this->post($this->marksUrl(), $review)->assertRedirect()->assertSessionHasNoErrors();
        $verified = $sent->fresh();
        $this->assertSame('Verified', $verified->status);
        $this->assertSame($sent->revision + 1, $verified->revision);
        $this->assertNotSame($sent->audit_id, $verified->audit_id);
        $this->assertSame($this->admin->id, $verified->reviewer->id);
        $this->assertSame($sent->submitted_by, $verified->submitted_by);
        $this->assertSame($sent->submitted_at->format('U.u'), $verified->submitted_at->format('U.u'));
        $this->assertSame($sent->author_id, $verified->author_id);
        $this->assertSame($sent->theory_mark, $verified->theory_mark);
        $this->assertSame($sent->practical_mark, $verified->practical_mark);
        $this->postJson($this->marksUrl(), $review)->assertConflict();
        $this->assertSame($verified->audit_id, $verified->fresh()->audit_id);
        foreach ([$sent, $verified] as $mark) {
            $this->assertDatabaseHas('audit_events', ['id' => $mark->audit_id, 'entity_id' => $mark->id, 'actor_id' => $this->admin->id]);
            $this->rejected(fn () => DB::table('audit_events')->where('id', $mark->audit_id)->delete(), 1644, 'append-only');
        }
        $this->populatedRollbackRefused();
        $this->assertSame('Verified', $verified->fresh()->status);
    }
}
