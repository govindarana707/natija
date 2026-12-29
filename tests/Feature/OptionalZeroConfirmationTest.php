<?php

namespace Tests\Feature;

use App\Models\ExamParticipant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationWorkflowTestCase;

class OptionalZeroConfirmationTest extends ExaminationWorkflowTestCase
{
    public function test_empty_amendment_can_rollback_and_remigrate(): void
    {
        $this->rollbackFile('2026_12_28_000100_add_optional_zero_confirmation.php');
        $this->assertFalse(Schema::hasColumn('exam_participants', 'optional_zero_confirmed_at'));
        $this->migrateFile('2026_12_28_000100_add_optional_zero_confirmation.php');
        $this->assertTrue(Schema::hasColumn('exam_participants', 'optional_zero_confirmed_at'));
    }

    public function test_explicit_zero_confirmation_is_audited_invalidated_and_frozen(): void
    {
        $optional = $this->subjectOffering($this->f['offering'], 'OPT', 'Optional');
        DB::table('exam_subjects')->insert($this->examSubjectRow($this->f['class'], $this->f['offering'], $optional, 'Optional'));
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $p = ExamParticipant::sole();
        $this->postJson($this->workflowUrl(), $this->rosterPayload('finalize'))->assertUnprocessable();
        $payload = $this->rosterPayload('confirm_zero', ['participant_id' => $p->id]);
        $this->post($this->workflowUrl(), $payload)->assertRedirect();
        $this->assertSame($this->admin->id, $p->fresh()->optional_zero_confirmed_by);
        $this->assertDatabaseHas('audit_events', ['action' => 'exam.roster_confirm_zero']);
        $this->postJson($this->workflowUrl(), $payload)->assertConflict();
        DB::table('enrollments')->where('id', $this->f['enrollment'])->update(['change_reason' => 'Changed provisional eligibility']);
        $this->assertNull($p->fresh()->optional_zero_confirmed_at);
        $this->postJson($this->workflowUrl(), $this->rosterPayload('finalize'))->assertUnprocessable();
        $this->post($this->workflowUrl(), $this->rosterPayload('confirm_zero', ['participant_id' => $p->id]))->assertRedirect();
        $this->post($this->workflowUrl(), $this->rosterPayload('finalize'))->assertRedirect();
        $this->assertDatabaseCount('participant_subjects', 1);
        $this->rejected(fn () => DB::table('exam_participants')->where('id', $p->id)->update(['optional_zero_confirmed_at' => null, 'optional_zero_confirmed_by' => null]), 1644, 'immutable');
        DB::table('enrollments')->where('id', $this->f['enrollment'])->update(['change_reason' => 'Later history']);
        $this->assertNotNull($p->fresh()->optional_zero_confirmed_at);
    }

    public function test_constraints_authorization_rollback_and_choice_invalidation(): void
    {
        $optional = $this->subjectOffering($this->f['offering'], 'OPT', 'Optional');
        DB::table('exam_subjects')->insert($this->examSubjectRow($this->f['class'], $this->f['offering'], $optional, 'Optional'));
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $p = ExamParticipant::sole();
        $this->rejected(fn () => DB::table('exam_participants')->where('id', $p->id)->update(['optional_zero_confirmed_by' => $this->admin->id]), 3819, 'ck_participants_optional_zero');
        DB::unprepared("CREATE TRIGGER reject_zero_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
        $this->postJson($this->workflowUrl(), $this->rosterPayload('confirm_zero', ['participant_id' => $p->id]))->assertStatus(500);
        $this->assertNull($p->fresh()->optional_zero_confirmed_at);
        DB::unprepared('DROP TRIGGER reject_zero_audit');
        $this->post($this->workflowUrl(), $this->rosterPayload('confirm_zero', ['participant_id' => $p->id]))->assertRedirect();
        DB::table('enrollment_subject_choices')->insert(['enrollment_id' => $this->f['enrollment'], 'class_offering_id' => $this->f['offering'], 'subject_offering_id' => $optional, 'selected_at' => '2026-06-01', 'selected_by' => $this->admin->id]);
        $this->assertNull($p->fresh()->optional_zero_confirmed_at);
        $this->postJson($this->workflowUrl(), $this->rosterPayload('confirm_zero', ['participant_id' => $p->id]))->assertUnprocessable();
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->postJson($this->workflowUrl(), $this->rosterPayload('confirm_zero', ['participant_id' => $p->id]))->assertForbidden();
    }
}
