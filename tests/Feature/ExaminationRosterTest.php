<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\ExamParticipant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationWorkflowTestCase;

class ExaminationRosterTest extends ExaminationWorkflowTestCase
{
    public function test_preparation_exclusion_restoration_and_finalization_freeze_history(): void
    {
        $this->get($this->workflowUrl('workflow'))->assertOk()->assertSee('No participants have been prepared.');
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $id = ExamParticipant::sole()->id;
        $this->post($this->workflowUrl(), $this->rosterPayload('exclude', ['participant_id' => $id]))->assertRedirect();
        $this->assertDatabaseHas('exam_participants', ['id' => $id, 'roster_status' => 'Excluded']);
        $this->post($this->workflowUrl(), $this->rosterPayload('restore', ['participant_id' => $id]))->assertRedirect();
        $this->schedulePreparedSubject();
        $stale = $this->rosterPayload('finalize');
        $this->post($this->workflowUrl(), $stale)->assertRedirect();
        $this->assertDatabaseHas('marks', ['participant_id' => $id, 'exam_subject_id' => $this->f['examSubject'], 'status' => 'Pending', 'revision' => 1, 'author_id' => null, 'theory_mark' => null, 'practical_mark' => null]);
        $snapshot = ExamParticipant::sole()->identity_snapshot;
        DB::table('students')->where('id', $this->f['student'])->update(['full_name' => 'Corrected Current Name']);
        DB::table('enrollments')->where('id', $this->f['enrollment'])->update(['status' => 'Withdrawn', 'ends_on' => '2026-07-05']);
        $this->assertSame($snapshot, ExamParticipant::sole()->identity_snapshot);
        $this->postJson($this->workflowUrl(), $stale)->assertConflict();
        $this->postJson($this->workflowUrl(), $this->rosterPayload('exclude', ['participant_id' => $id]))->assertConflict();
        $this->assertDatabaseCount('audit_events', 6);
        $this->assertDatabaseHas('audit_events', ['action' => 'exam.symbol_allocated']);
        $this->assertDatabaseHas('audit_events', ['action' => 'exam.schedule_saved']);
    }

    public function test_optional_actions_are_rejected_and_complete_coverage_is_required(): void
    {
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $this->postJson($this->workflowUrl(), $this->rosterPayload('confirm_zero', ['participant_id' => ExamParticipant::sole()->id]))->assertUnprocessable();
        $this->assertDatabaseCount('marks', 0);
        $this->schedulePreparedSubject();
        $this->post($this->workflowUrl(), $this->rosterPayload('finalize'))->assertRedirect();
        $this->assertDatabaseHas('marks', ['exam_subject_id' => $this->f['examSubject'], 'status' => 'Pending', 'revision' => 1, 'author_id' => null, 'theory_mark' => null, 'practical_mark' => null]);
    }

    public function test_pending_ambiguous_and_unproven_terminal_enrollments_cannot_be_overridden(): void
    {
        DB::table('enrollments')->where('id', $this->f['enrollment'])->update(['status' => 'Pending']);
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $this->assertDatabaseCount('exam_participants', 0);
        DB::table('enrollments')->where('id', $this->f['enrollment'])->update(['status' => 'Withdrawn', 'ends_on' => '2026-07-05']);
        $this->postJson($this->workflowUrl(), $this->rosterPayload())->assertUnprocessable();
        AuditEvent::forceCreate(['actor_id' => $this->admin->id, 'actor_kind' => 'Staff', 'action' => 'student.enrolled', 'correlation_id' => (string) Str::uuid(), 'entity_type' => 'Enrollment', 'entity_id' => $this->f['enrollment'], 'after_data' => ['status' => 'Active'], 'occurred_at' => '2026-04-15']);
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $this->schedulePreparedSubject();
        $this->post($this->workflowUrl(), $this->rosterPayload('finalize'))->assertRedirect();
        $this->assertDatabaseCount('exam_participants', 1);
    }

    public function test_authorization_stale_scope_validation_and_audit_rollback(): void
    {
        $this->postJson($this->workflowUrl(), $this->rosterPayload('prepare', ['expected_revision' => 999]))->assertConflict();
        $this->postJson($this->workflowUrl(), $this->rosterPayload('prepare', ['confirmed' => 0]))->assertUnprocessable();
        DB::unprepared("CREATE TRIGGER reject_roster_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic roster audit failure'");
        $this->postJson($this->workflowUrl(), $this->rosterPayload())->assertStatus(500);
        $this->assertDatabaseCount('exam_participants', 0);
        $this->assertSame(1, (int) DB::table('examinations')->where('id', $this->f['exam'])->value('revision'));
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->get($this->workflowUrl('workflow'))->assertForbidden();
        $this->postJson($this->workflowUrl(), $this->rosterPayload())->assertForbidden();
    }

    private function schedulePreparedSubject(): void
    {
        $this->post($this->workflowUrl('schedule'), [
            'expected_revision' => DB::table('examinations')->value('revision'), 'schedule_revision' => 0, 'exam_subject_id' => $this->f['examSubject'],
            'starts_at' => '2026-07-15T10:00:00', 'ends_at' => '2026-07-15T11:00:00', 'reason' => 'Synthetic schedule', 'confirmed' => 1,
        ])->assertRedirect();
    }
}
