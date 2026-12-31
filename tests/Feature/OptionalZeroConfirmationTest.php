<?php

namespace Tests\Feature;

use App\Models\ExamParticipant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationWorkflowTestCase;

class OptionalZeroConfirmationTest extends ExaminationWorkflowTestCase
{
    public function test_optional_choice_tables_and_confirmation_columns_are_retired(): void
    {
        $this->assertFalse(Schema::hasTable('enrollment_subject_choices'));
        $this->assertFalse(Schema::hasTable('participant_subjects'));
        foreach (['optional_zero_confirmed_at', 'optional_zero_confirmed_by'] as $column) {
            $this->assertFalse(Schema::hasColumn('exam_participants', $column));
        }
        $this->rejected(fn () => DB::table('exam_subjects')->where('id', $this->f['examSubject'])
            ->update(['requirement_kind' => 'Optional']), 3819, 'ck_exam_subjects_requirement_kind');
    }

    public function test_compulsory_applicability_rejects_forged_zero_confirmation_and_freezes_at_finalization(): void
    {
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect()->assertSessionHasNoErrors();
        $participant = ExamParticipant::sole();
        $this->assertDatabaseCount('marks', 0);
        $this->postJson($this->workflowUrl(), $this->rosterPayload('confirm_zero', ['participant_id' => $participant->id]))->assertUnprocessable();
        $this->postJson($this->workflowUrl(), $this->rosterPayload('finalize', ['optional_zero_confirmed_by' => 1]))->assertUnprocessable();
        $this->assertNull(DB::table('exam_classes')->value('roster_confirmed_at'));
        $this->finalizeRoster();
        $this->assertDatabaseHas('marks', ['participant_id' => $participant->id, 'exam_subject_id' => $this->f['examSubject'], 'status' => 'Pending']);
        $this->rejected(fn () => DB::table('marks')->delete(), 1644, 'Frozen marks');
        $this->assertDatabaseCount('marks', 1);
    }

    public function test_required_subject_authorization_and_receipt_rollback(): void
    {
        $url = $this->workflowUrl();
        $payload = $this->rosterPayload();
        $teacher = CombinedTeacherFixtures::account(['name' => 'Teacher', 'username' => 'roster.teacher',
            'password' => 'synthetic-only', 'role' => 'Teacher', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($teacher)->postJson($url, $payload)->assertForbidden();
        $this->actingAs($this->admin);
        DB::unprepared("CREATE TRIGGER deny_roster_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic failure'");
        $this->postJson($url, $payload)->assertServerError();
        $this->assertDatabaseCount('marks', 0);
        $this->assertDatabaseCount('exam_participants', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }
}
