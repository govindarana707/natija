<?php

namespace Tests\Feature;

use App\Models\ExamParticipant;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationWorkflowTestCase;

class ExaminationSymbolsTest extends ExaminationWorkflowTestCase
{
    public function test_school_sequence_is_global_and_processed_history_blocks_correction(): void
    {
        $this->finalizeRoster();
        $this->post($this->workflowUrl('symbols'), $this->payload(['mode' => 'Automatic', 'symbol' => null]))->assertRedirect();
        $first = ExamParticipant::sole();
        $exam = DB::table('examinations')->insertGetId($this->examRow($this->f['session'], 'EXM000002', 'Another Exam'));
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $this->f['session'], $this->f['offering']) + ['roster_confirmed_by' => $this->admin->id, 'roster_confirmed_at' => now()]);
        DB::table('examinations')->where('id', $exam)->update(['symbol_bs_year' => 2084]);
        $p = ExamParticipant::sole();
        $other = ExamParticipant::forceCreate(array_replace($p->only(['class_id', 'student_id', 'enrollment_id', 'section_label', 'identity_snapshot', 'reason', 'recorded_by']), ['exam_id' => $exam, 'exam_class_id' => $class]));
        $this->post('/admin/examinations/'.$exam.'/classes/'.$class.'/symbols', $this->payload(['expected_revision' => 1, 'participant_id' => $other->id, 'mode' => 'Automatic', 'symbol' => null]))->assertRedirect();
        $this->assertDatabaseHas('exam_participants', ['id' => $other->id, 'symbol' => '2084000002']);
        $this->assertDatabaseHas('school_profile', ['next_symbol' => 3]);
        $this->get($this->workflowUrl('workflow'))->assertOk()->assertDontSee('Save Symbol');
        DB::table('result_runs')->insert(['exam_class_id' => $this->f['class'], 'run_no' => 1, 'source_revision' => 1, 'configuration_revision' => 1, 'roster_revision' => 1, 'grading_policy_id' => DB::table('exam_classes')->where('id', $this->f['class'])->value('grading_policy_id'), 'calculation_version' => 'synthetic-v1', 'request_key' => '00000000-0000-4000-8000-000000000001', 'school_snapshot' => '{}', 'policy_snapshot' => '{}', 'input_manifest' => '{}', 'processed_by' => $this->admin->id]);
        $this->postJson($this->workflowUrl('symbols'), $this->payload(['symbol' => 'CORRECTED']))->assertConflict();
        $this->get($this->workflowUrl('workflow'))->assertOk()->assertDontSee('Save Symbol');
        $this->assertSame($first->symbol, $first->fresh()->symbol);
    }

    private function payload(array $changes = []): array
    {
        return array_replace(['expected_revision' => (int) DB::table('examinations')->where('id', $this->f['exam'])->value('revision'), 'participant_id' => ExamParticipant::value('id'), 'mode' => 'Manual', 'symbol' => ' sample-01 ', 'reason' => 'Confirmed synthetic symbol', 'confirmed' => 1], $changes);
    }

    public function test_manual_symbols_normalize_lock_year_and_reject_reallocation(): void
    {
        $this->finalizeRoster();
        $this->post($this->workflowUrl('symbols'), $this->payload())->assertRedirect();
        $old = ExamParticipant::sole();
        $this->assertSame('SAMPLE-01', $old->symbol);
        $this->assertNotNull(DB::table('examinations')->where('id', $this->f['exam'])->value('symbol_year_locked_at'));
        $this->postJson($this->workflowUrl('symbols'), $this->payload(['symbol' => 'NEW']))->assertConflict();
        $this->rejected(fn () => DB::table('exam_participants')->update(['symbol' => 'NEW']), 1644, 'immutable');
        $this->rejected(fn () => DB::table('exam_participants')->delete(), 1644, 'permanent');
        $this->assertSame('SAMPLE-01', $old->fresh()->symbol);
        $this->assertDatabaseHas('audit_events', ['action' => 'exam.symbol_allocated']);
    }

    public function test_automatic_sequence_skips_manual_reservations_and_rejects_backwards_or_exhausted_counters(): void
    {
        $this->finalizeRoster();
        foreach (['é', 'with space', str_repeat('A', 31)] as $bad) {
            $this->postJson($this->workflowUrl('symbols'), $this->payload(['symbol' => $bad]))->assertUnprocessable();
        }
        $this->post($this->workflowUrl('symbols'), $this->payload(['symbol' => '2083000001']))->assertRedirect();
        $p = ExamParticipant::sole();
        $exam = DB::table('examinations')->insertGetId($this->examRow($this->f['session'], 'EXM000002', 'Second'));
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $this->f['session'], $this->f['offering']) + ['roster_confirmed_by' => $this->admin->id, 'roster_confirmed_at' => now()]);
        $other = ExamParticipant::forceCreate($p->only(['class_id', 'student_id', 'enrollment_id', 'section_label', 'identity_snapshot', 'reason', 'recorded_by']) + ['exam_id' => $exam, 'exam_class_id' => $class]);
        $url = '/admin/examinations/'.$exam.'/classes/'.$class.'/symbols';
        $data = ['expected_revision' => 1, 'participant_id' => $other->id];
        $this->postJson($url, $this->payload($data + ['symbol' => '2083000001']))->assertUnprocessable();
        $this->post($url, $this->payload($data + ['mode' => 'Automatic', 'symbol' => null]))->assertRedirect();
        $this->assertSame('2083000002', $other->fresh()->symbol);
        $this->assertDatabaseHas('school_profile', ['next_symbol' => 3]);
        $this->rejected(fn () => DB::table('school_profile')->update(['next_symbol' => 1]), 1644, 'decrease');
    }

    public function test_finalization_scope_audit_and_role_boundaries_fail_closed(): void
    {
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $this->postJson($this->workflowUrl('symbols'), $this->payload())->assertConflict();
        $this->post($this->workflowUrl('schedule'), ['expected_revision' => $this->payload()['expected_revision'], 'schedule_revision' => 0, 'exam_subject_id' => $this->f['examSubject'], 'starts_at' => '2026-07-15T10:00:00', 'ends_at' => '2026-07-15T11:00:00', 'reason' => 'Synthetic schedule', 'confirmed' => 1])->assertRedirect();
        $this->post($this->workflowUrl(), $this->rosterPayload('finalize'))->assertRedirect();
        $this->postJson($this->workflowUrl('symbols'), $this->payload(['participant_id' => 999]))->assertNotFound();
        DB::unprepared("CREATE TRIGGER reject_symbol_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic symbol audit failure'");
        $this->postJson($this->workflowUrl('symbols'), $this->payload(['mode' => 'Automatic', 'symbol' => null]))->assertStatus(500);
        $this->assertNull(ExamParticipant::sole()->symbol);
        $this->assertDatabaseHas('school_profile', ['next_symbol' => 1]);
        $this->assertDatabaseCount('identifier_sequences', 0);
        $this->assertNull(DB::table('examinations')->where('id', $this->f['exam'])->value('symbol_year_locked_at'));
        DB::unprepared('DROP TRIGGER reject_symbol_audit');
        DB::table('school_profile')->update(['next_symbol' => 1000000]);
        $this->postJson($this->workflowUrl('symbols'), $this->payload(['mode' => 'Automatic', 'symbol' => null]))->assertUnprocessable();
        $this->assertNull(ExamParticipant::sole()->symbol);
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->postJson($this->workflowUrl('symbols'), $this->payload())->assertForbidden();
    }
}
