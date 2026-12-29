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
        $this->get($this->workflowUrl('workflow'))->assertOk()->assertSee('No participants prepared.');
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $id = ExamParticipant::sole()->id;
        $this->post($this->workflowUrl(), $this->rosterPayload('exclude', ['participant_id' => $id]))->assertRedirect();
        $this->assertDatabaseHas('exam_participants', ['id' => $id, 'roster_status' => 'Excluded']);
        $this->post($this->workflowUrl(), $this->rosterPayload('restore', ['participant_id' => $id]))->assertRedirect();
        $stale = $this->rosterPayload('finalize');
        $this->post($this->workflowUrl(), $stale)->assertRedirect();
        $this->assertDatabaseHas('participant_subjects', ['participant_id' => $id, 'exam_subject_id' => $this->f['examSubject'], 'is_applicable' => 1]);
        $snapshot = ExamParticipant::sole()->identity_snapshot;
        DB::table('students')->where('id', $this->f['student'])->update(['full_name' => 'Corrected Current Name']);
        DB::table('enrollments')->where('id', $this->f['enrollment'])->update(['status' => 'Withdrawn', 'ends_on' => '2026-07-05']);
        $this->assertSame($snapshot, ExamParticipant::sole()->identity_snapshot);
        $this->postJson($this->workflowUrl(), $stale)->assertConflict();
        $this->postJson($this->workflowUrl(), $this->rosterPayload('exclude', ['participant_id' => $id]))->assertConflict();
        $this->assertDatabaseCount('audit_events', 4);
    }

    public function test_missing_optional_confirmation_and_history_fail_closed_but_valid_choices_work(): void
    {
        $optional = $this->subjectOffering($this->f['offering'], 'OPT-9', 'Optional');
        $examOptional = DB::table('exam_subjects')->insertGetId($this->examSubjectRow($this->f['class'], $this->f['offering'], $optional, 'Optional'));
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $this->postJson($this->workflowUrl(), $this->rosterPayload('finalize'))->assertUnprocessable();
        $this->assertDatabaseCount('participant_subjects', 0);
        DB::table('enrollment_subject_choices')->insert(['enrollment_id' => $this->f['enrollment'], 'class_offering_id' => $this->f['offering'], 'subject_offering_id' => $optional, 'selected_at' => '2026-06-01', 'selected_by' => $this->admin->id]);
        $this->post($this->workflowUrl(), $this->rosterPayload('finalize'))->assertRedirect();
        $this->assertDatabaseHas('participant_subjects', ['exam_subject_id' => $examOptional, 'is_applicable' => 1]);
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
}
