<?php

namespace Tests\Feature;

use App\Models\MarksBatch;
use App\Models\MarksSubmission;
use App\Models\SubmittedMark;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksWorkflowTestCase;

class MarksReviewTest extends MarksWorkflowTestCase
{
    private function submitted(): void
    {
        $this->post($this->marksUrl(), $this->draft(['theory_mark' => '35.00', 'practical_mark' => '20.00']))->assertRedirect();
        $this->post($this->marksUrl(), $this->marksScope() + ['action' => 'submit', 'confirmed' => 1])->assertRedirect();
    }

    private function review(string $action = 'verify', array $changes = []): array
    {
        return array_replace($this->marksScope() + ['action' => $action, 'submission_id' => MarksBatch::sole()->current_submission_id, 'reason' => 'Explicit synthetic review', 'confirmed' => 1], $changes);
    }

    public function test_admin_return_correction_resubmission_and_verification_preserve_history(): void
    {
        $this->submitted();
        $old = SubmittedMark::sole();
        $this->get($this->selectedMarksUrl())->assertOk()->assertSee('Verify Marks')->assertSee('Return for Correction');
        $this->post($this->marksUrl(), $this->review('return'))->assertRedirect();
        $this->assertSame('Returned', MarksBatch::sole()->status);
        $this->post($this->marksUrl(), $this->draft(['theory_mark' => '40.00', 'practical_mark' => '20.00']))->assertRedirect();
        $this->post($this->marksUrl(), $this->marksScope() + ['action' => 'submit', 'confirmed' => 1])->assertRedirect();
        $this->post($this->marksUrl(), $this->review())->assertRedirect();
        $this->assertSame('Verified', MarksBatch::sole()->status);
        $this->assertSame('35.00', $old->fresh()->theory_mark);
        $this->assertDatabaseCount('marks_submissions', 2);
        $this->assertDatabaseCount('submitted_marks', 2);
        $this->assertDatabaseHas('marks_submissions', ['submission_no' => 1, 'status' => 'Returned', 'review_reason' => 'Explicit synthetic review']);
        $this->postJson($this->marksUrl(), $this->review('return'))->assertConflict();
    }

    public function test_reason_revision_role_and_audit_failure_cannot_bypass_review(): void
    {
        $this->submitted();
        $this->postJson($this->marksUrl(), $this->review('verify', ['reason' => '']))->assertUnprocessable();
        $this->postJson($this->marksUrl(), $this->review('verify', ['submission_id' => 999]))->assertConflict();
        $this->postJson($this->marksUrl(), $this->review('verify', ['batch_revision' => 999]))->assertConflict();
        DB::unprepared("CREATE TRIGGER reject_marks_review_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic review audit failure'");
        $this->postJson($this->marksUrl(), $this->review())->assertStatus(500);
        $this->assertSame('Submitted', MarksSubmission::sole()->status);
        $this->assertSame('Submitted', MarksBatch::sole()->status);
        $this->assignedTeacher();
        $this->postJson($this->marksUrl(true), $this->review())->assertForbidden();
    }

    public function test_invalid_legacy_snapshot_cannot_be_verified_but_can_be_returned(): void
    {
        $this->submitted();
        $batch = MarksBatch::sole();
        $old = SubmittedMark::sole();
        $bad = MarksSubmission::forceCreate(['batch_id' => $batch->id, 'submission_no' => 2, 'draft_revision' => 99, 'submitted_by' => $this->admin->id, 'submitted_at' => now(), 'status' => 'Submitted']);
        SubmittedMark::forceCreate($old->only(['batch_id', 'marks_entry_id', 'participant_subject_id', 'practical_mark', 'theory_absent', 'practical_absent', 'author_id', 'last_editor_id']) + ['submission_id' => $bad->id, 'theory_mark' => '75.01']);
        $batch->forceFill(['current_submission_id' => $bad->id, 'draft_revision' => 99, 'last_submission_no' => 2])->save();
        $this->postJson($this->marksUrl(), $this->review())->assertUnprocessable();
        $this->post($this->marksUrl(), $this->review('return'))->assertRedirect();
        $this->assertSame('Returned', $bad->fresh()->status);
        $this->assertSame('75.01',$bad->marks()->sole()->theory_mark);
    }
}
