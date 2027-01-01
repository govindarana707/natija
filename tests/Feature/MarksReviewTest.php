<?php

namespace Tests\Feature;

use App\Models\Mark;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksWorkflowTestCase;

class MarksReviewTest extends MarksWorkflowTestCase
{
    private function submitted(): void
    {
        $this->post($this->marksUrl(), $this->draft(['theory_mark' => '35.00', 'practical_mark' => '20.00']))->assertRedirect();
        $this->post($this->marksUrl(), $this->transition('submit'))->assertRedirect();
    }

    private function review(string $action = 'verify', array $changes = []): array
    {
        return $this->transition($action, $changes);
    }

    public function test_admin_return_correction_resubmission_and_verification_preserve_history(): void
    {
        $this->submitted();
        $this->get($this->selectedMarksUrl())->assertOk()->assertSee('Verify Marks')->assertSee('Return for Correction');
        $this->post($this->marksUrl(), $this->review('return'))->assertRedirect();
        $this->assertSame('Returned', Mark::sole()->status);
        $this->get($this->selectedMarksUrl(), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('<details class="roster-review">', false)
            ->assertSeeInOrder(['Returned', 'Explicit synthetic review'])->assertSee('Save Draft');
        $this->post($this->marksUrl(), $this->draft(['theory_mark' => '40.00', 'practical_mark' => '20.00']))->assertRedirect();
        $this->post($this->marksUrl(), $this->transition('submit'))->assertRedirect();
        $this->post($this->marksUrl(), $this->review())->assertRedirect();
        $this->assertSame('Verified', Mark::sole()->status);
        $this->assertSame('35.00', DB::table('audit_events')->where('action', 'marks.returned')->value('before_data->theory_mark'));
        $this->assertSame(2, DB::table('audit_events')->where('action', 'marks.submitted')->count());
        $this->assertSame(2, DB::table('audit_events')->whereIn('action', ['marks.returned', 'marks.verified'])->count());
        $this->assertDatabaseHas('audit_events', ['action' => 'marks.returned', 'reason' => 'Explicit synthetic review']);
        $this->postJson($this->marksUrl(), $this->review('return'))->assertConflict();
    }

    public function test_reason_revision_role_and_audit_failure_cannot_bypass_review(): void
    {
        $this->submitted();
        $this->postJson($this->marksUrl(), $this->review('verify', ['reason' => '']))->assertUnprocessable();
        $this->postJson($this->marksUrl(), $this->review('verify', ['rows' => [['mark_id' => Mark::sole()->id, 'expected_revision' => 999]]]))->assertConflict();
        $this->postJson($this->marksUrl(), $this->review('verify', ['source_revision' => 999]))->assertConflict();
        DB::unprepared("CREATE TRIGGER reject_marks_review_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic review audit failure'");
        $this->postJson($this->marksUrl(), $this->review())->assertStatus(500);
        $this->assertDatabaseMissing('audit_events', ['action' => 'marks.verified']);
        $this->assertSame('Submitted', Mark::sole()->status);
        $this->assignedTeacher();
        $this->postJson($this->marksUrl(true), $this->review())->assertForbidden();
    }

    public function test_invalid_legacy_snapshot_cannot_be_verified_but_can_be_returned(): void
    {
        $this->submitted();
        $old = Mark::sole();
        DB::table('exam_subjects')->where('id', $old->exam_subject_id)->update(['theory_max' => '34.99']);
        $this->postJson($this->marksUrl(), $this->review())->assertUnprocessable();
        $this->post($this->marksUrl(), $this->review('return'))->assertRedirect();
        $this->assertSame('Returned', $old->fresh()->status);
        $this->assertSame('35.00', $old->fresh()->theory_mark);
    }
}
