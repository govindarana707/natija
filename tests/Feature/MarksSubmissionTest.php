<?php

namespace Tests\Feature;

use App\Models\MarksBatch;
use App\Models\MarksEntry;
use App\Models\MarksSubmission;
use App\Models\SubmittedMark;
use App\Models\TeacherAssignment;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\MarksWorkflowTestCase;

class MarksSubmissionTest extends MarksWorkflowTestCase
{
    private function submission(array $changes = []): array
    {
        return array_replace($this->marksScope() + ['action' => 'submit', 'confirmed' => 1], $changes);
    }

    public function test_complete_saved_batch_requires_confirmation_and_locks_ordinary_changes(): void
    {
        $this->post($this->marksUrl(), $this->draft())->assertRedirect();
        $this->postJson($this->marksUrl(), $this->submission())->assertUnprocessable();
        $this->postJson($this->marksUrl(), $this->submission(['confirmed' => 0]))->assertUnprocessable();
        $this->postJson($this->marksUrl(), $this->submission(['rows' => $this->draft()['rows']]))->assertUnprocessable();
        $this->post($this->marksUrl(), $this->draft(['theory_mark' => '75.00', 'practical_mark' => '25.00']))->assertRedirect();
        $this->get($this->selectedMarksUrl())->assertOk()->assertSee('Confirm Submit Marks');
        $stale = $this->submission();
        $this->post($this->marksUrl(), $stale)->assertRedirect();
        $batch = MarksBatch::sole();
        $header = MarksSubmission::sole();
        $this->assertSame('Submitted', $batch->status);
        $this->assertSame($header->id, $batch->current_submission_id);
        $this->assertSame($batch->draft_revision, $header->draft_revision);
        $this->assertDatabaseHas('submitted_marks', ['submission_id' => $header->id, 'theory_mark' => '75.00', 'practical_mark' => '25.00', 'author_id' => $this->admin->id]);
        $this->postJson($this->marksUrl(), $stale)->assertConflict();
        $this->postJson($this->marksUrl(), $this->draft(['theory_mark' => '1.00']))->assertConflict();
        $this->get($this->selectedMarksUrl())->assertOk()->assertSee('Read-only:')->assertDontSee('Save Draft');
        $header->forceFill(['status' => 'Verified', 'reviewed_by' => $this->admin->id, 'reviewed_at' => now()])->save();
        $batch->status = 'Verified';
        $batch->save();
        $this->postJson($this->marksUrl(), $this->draft())->assertConflict();
        $this->assertDatabaseCount('marks_submissions', 1);
        $this->assertDatabaseCount('submitted_marks', 1);
    }

    public function test_absence_snapshot_and_submission_audit_failure_roll_back_atomically(): void
    {
        $this->post($this->marksUrl(), $this->draft(['theory_mark' => null, 'theory_absent' => true, 'practical_mark' => '0.00']))->assertRedirect();
        $source = DB::table('exam_classes')->where('id', $this->f['class'])->value('source_revision');
        DB::unprepared("CREATE TRIGGER reject_submission_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic submission audit failure'");
        $data = $this->submission();
        $this->postJson($this->marksUrl(), $data)->assertStatus(500);
        $this->assertDatabaseCount('marks_submissions', 0);
        $this->assertDatabaseCount('submitted_marks', 0);
        $this->assertSame('Draft', MarksBatch::sole()->status);
        $this->assertNull(MarksBatch::sole()->current_submission_id);
        $this->assertSame($source, DB::table('exam_classes')->where('id', $this->f['class'])->value('source_revision'));
        DB::unprepared('DROP TRIGGER reject_submission_audit');
        $this->post($this->marksUrl(), $data)->assertRedirect();
        $snapshot = SubmittedMark::sole();
        $this->assertTrue($snapshot->theory_absent);
        $this->assertNull($snapshot->theory_mark);
        $this->assertSame('0.00', $snapshot->practical_mark);
    }

    public function test_replacement_edits_and_resubmission_preserve_authorship_and_immutable_revisions(): void
    {
        [$original,$assignment] = $this->assignedTeacher();
        $this->post($this->marksUrl(true), $this->draft(['theory_mark' => '20.00', 'practical_mark' => '10.00']))->assertRedirect();
        $assignment->forceFill(['status' => 'Ended', 'ends_at' => now()])->save();
        $replacement = CombinedTeacherFixtures::account(['name' => 'Synthetic Replacement', 'username' => 'replacement.teacher', 'password' => 'synthetic-password', 'role' => 'Teacher', 'status' => 'Active', 'auth_version' => 1, 'must_change_password' => false]);
        $teacher = CombinedTeacherFixtures::create($assignment->teacher->only(['full_name', 'gender', 'dob', 'phone', 'address', 'qualification', 'designation', 'joining_date']) + ['teacher_code' => 'TCH0002', 'user_id' => $replacement->id]);
        TeacherAssignment::forceCreate(['teacher_user_id' => $teacher->id, 'class_offering_id' => $this->f['offering'], 'cohort_id' => $this->f['cohort'], 'subject_offering_id' => $this->f['subject'], 'starts_at' => now(), 'ends_at' => now()->addDay(), 'status' => 'Active', 'reason' => 'Synthetic replacement fixture', 'assigned_by' => $this->admin->id]);
        $this->actingAs($replacement)->withSession(['staff_auth_version' => 1]);
        $this->post($this->marksUrl(true), $this->draft(['theory_mark' => '30.00', 'practical_mark' => '10.00']))->assertRedirect();
        $entry = MarksEntry::sole();
        $this->assertSame($original->id, $entry->created_by);
        $this->assertSame($assignment->id, $entry->created_assignment_id);
        $this->assertSame($replacement->id, $entry->last_modified_by);
        $this->post($this->marksUrl(true), $this->submission())->assertRedirect();
        $old = SubmittedMark::sole();
        $this->assertSame($original->id, $old->author_id);
        $this->assertSame($replacement->id, $old->last_editor_id);
        MarksSubmission::sole()->forceFill(['status' => 'Returned', 'reviewed_by' => $this->admin->id, 'reviewed_at' => now(), 'review_reason' => 'Synthetic return fixture'])->save();
        MarksBatch::sole()->forceFill(['status' => 'Returned'])->save();
        $this->post($this->marksUrl(true), $this->draft(['theory_mark' => '31.00', 'practical_mark' => '10.00']))->assertRedirect();
        $this->post($this->marksUrl(true), $this->submission())->assertRedirect();
        $this->assertDatabaseCount('marks_submissions', 2);
        $this->assertDatabaseCount('submitted_marks', 2);
        $this->assertSame('30.00', $old->fresh()->theory_mark);
        $this->assertSame(2, MarksBatch::sole()->last_submission_no);
        try {
            DB::table('submitted_marks')->where('id', $old->id)->update(['theory_mark' => '0.00']);
            $this->fail('Expected immutable snapshot');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }
    }

    public function test_noneditable_exam_states_and_processed_sources_cannot_be_bypassed(): void
    {
        foreach (['Draft', 'Scheduled', 'In Progress', 'Processing', 'Completed', 'Archived'] as $state) {
            DB::table('examinations')->where('id', $this->f['exam'])->update(['status' => $state]);
            $this->postJson($this->marksUrl(), $this->draft())->assertConflict();
        }
        DB::table('examinations')->where('id', $this->f['exam'])->update(['status' => 'Marks Entry']);
        $this->post($this->marksUrl(), $this->draft(['practical_mark' => '10.00']))->assertRedirect();
        DB::table('result_runs')->insert(['exam_class_id' => $this->f['class'], 'run_no' => 1, 'source_revision' => 1, 'configuration_revision' => 1, 'roster_revision' => 1, 'grading_policy_id' => DB::table('exam_classes')->where('id', $this->f['class'])->value('grading_policy_id'), 'calculation_version' => 'synthetic-v1', 'request_key' => '00000000-0000-4000-8000-000000000001', 'school_snapshot' => '{}', 'policy_snapshot' => '{}', 'input_manifest' => '{}', 'processed_by' => $this->admin->id]);
        $this->postJson($this->marksUrl(), $this->draft())->assertConflict();
        $this->postJson($this->marksUrl(), $this->submission())->assertConflict();
        $this->assertDatabaseCount('marks_submissions', 0);
    }
}
