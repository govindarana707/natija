<?php

namespace Tests\Feature;

use App\Models\Mark;
use App\Models\TeacherAssignment;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\MarksWorkflowTestCase;

class MarksSubmissionTest extends MarksWorkflowTestCase
{
    private function submission(array $changes = []): array
    {
        return $this->transition('submit', $changes);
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
        $header = Mark::sole();
        $this->assertSame('Submitted', $header->status);
        $this->assertSame($this->admin->id, $header->submitted_by);
        $this->assertSame(4, $header->revision);
        $this->assertDatabaseHas('marks', ['id' => $header->id, 'theory_mark' => '75.00', 'practical_mark' => '25.00', 'author_id' => $this->admin->id]);
        $this->postJson($this->marksUrl(), $stale)->assertConflict();
        $this->postJson($this->marksUrl(), $this->draft(['theory_mark' => '1.00']))->assertConflict();
        $this->get($this->selectedMarksUrl())->assertOk()->assertSee('Read-only:')->assertDontSee('Save Draft');
        $this->post($this->marksUrl(), $this->transition('verify'))->assertSessionHasNoErrors()->assertRedirect();
        // SQL also rejects a review outside the controlled service.
        $this->rejected(fn () => DB::table('marks')->update(['status' => 'Returned']), 1644, 'revision');
        $this->postJson($this->marksUrl(), $this->draft())->assertConflict();
        $this->assertDatabaseCount('marks', 1);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'marks.submitted')->count());
    }

    public function test_absence_snapshot_and_submission_audit_failure_roll_back_atomically(): void
    {
        $this->post($this->marksUrl(), $this->draft(['theory_mark' => null, 'theory_absent' => true, 'practical_mark' => '0.00']))->assertRedirect();
        $source = DB::table('exam_classes')->where('id', $this->f['class'])->value('source_revision');
        DB::unprepared("CREATE TRIGGER reject_submission_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic submission audit failure'");
        $data = $this->submission();
        $this->postJson($this->marksUrl(), $data)->assertStatus(500);
        $this->assertNull(Mark::sole()->submitted_at);
        $this->assertSame('Draft', Mark::sole()->status);
        $this->assertNull(Mark::sole()->submitted_by);
        $this->assertSame($source, DB::table('exam_classes')->where('id', $this->f['class'])->value('source_revision'));
        DB::unprepared('DROP TRIGGER reject_submission_audit');
        $this->post($this->marksUrl(), $data)->assertRedirect();
        $snapshot = Mark::sole();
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
        TeacherAssignment::forceCreate(['teacher_user_id' => $teacher->id, 'class_id' => $this->f['offering'], 'section_label' => $this->f['cohort'], 'subject_id' => $this->f['subject'], 'starts_at' => now(), 'ends_at' => now()->addDay(), 'status' => 'Active', 'reason' => 'Synthetic replacement fixture', 'assigned_by' => $this->admin->id]);
        $this->actingAs($replacement)->withSession(['staff_auth_version' => 1]);
        $this->post($this->marksUrl(true), $this->draft(['theory_mark' => '30.00', 'practical_mark' => '10.00']))->assertRedirect();
        $entry = Mark::sole();
        $this->assertSame($original->id, $entry->author_id);
        $this->assertSame($assignment->id, $entry->original_assignment_id);
        $this->assertSame($replacement->id, $entry->last_editor_id);
        $this->post($this->marksUrl(true), $this->submission())->assertRedirect();
        $old = Mark::sole();
        $this->assertSame($original->id, $old->author_id);
        $this->assertSame($replacement->id, $old->last_editor_id);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $this->post($this->marksUrl(), $this->transition('return'))->assertRedirect();
        $this->actingAs($replacement)->withSession(['staff_auth_version' => 1]);
        $this->post($this->marksUrl(true), $this->draft(['theory_mark' => '31.00', 'practical_mark' => '10.00']))->assertRedirect();
        $this->post($this->marksUrl(true), $this->submission())->assertRedirect();
        $this->assertSame(2, DB::table('audit_events')->where('action', 'marks.submitted')->count());
        $this->assertSame(2, DB::table('audit_events')->where('action', 'marks.submitted')->distinct()->count('correlation_id'));
        $this->assertSame('30.00', DB::table('audit_events')->where('action', 'marks.submitted')->orderBy('id')->value('after_data->theory_mark'));
        $this->assertSame('Submitted', Mark::sole()->status);
        try {
            DB::table('audit_events')->where('action', 'marks.submitted')->update(['after_data' => '{}']);
            $this->fail('Expected immutable snapshot');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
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
        $this->assertNull(Mark::sole()->submitted_at);
    }
}
