<?php

namespace Tests\Feature;

use App\Models\ExamParticipant;
use App\Models\IdentifierSequence;
use App\Models\ParticipantSymbol;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationWorkflowTestCase;

class ExaminationSymbolsTest extends ExaminationWorkflowTestCase
{
    public function test_annual_sequence_is_global_and_processed_history_blocks_correction(): void
    {
        $this->finalizeRoster();
        $this->post($this->workflowUrl('symbols'), $this->payload(['mode' => 'Automatic', 'symbol' => null]))->assertRedirect();
        $first = ParticipantSymbol::sole();
        $exam = DB::table('examinations')->insertGetId($this->examRow($this->f['session'], 'EXM000002', 'Another Exam'));
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $this->f['session'], $this->f['offering']) + ['roster_confirmed_by' => $this->admin->id, 'roster_confirmed_at' => now()]);
        $p = ExamParticipant::sole();
        $other = ExamParticipant::forceCreate(array_replace($p->only(['class_offering_id', 'student_id', 'enrollment_id', 'cohort_id', 'identity_snapshot', 'reason', 'recorded_by']), ['exam_id' => $exam, 'exam_class_id' => $class]));
        $this->post('/admin/examinations/'.$exam.'/classes/'.$class.'/symbols', $this->payload(['expected_revision' => 1, 'participant_id' => $other->id, 'current_symbol_id' => 0, 'mode' => 'Automatic', 'symbol' => null]))->assertRedirect();
        $this->assertDatabaseHas('participant_symbols', ['participant_id' => $other->id, 'symbol' => '2083000002']);
        $this->assertDatabaseHas('identifier_sequences', ['kind' => 'Symbol', 'scope_key' => 'bs:2083', 'next_number' => 3]);
        $this->get($this->workflowUrl('workflow'))->assertOk()->assertSee('Save Symbol');
        DB::table('result_runs')->insert(['exam_class_id' => $this->f['class'], 'run_no' => 1, 'source_revision' => 1, 'configuration_revision' => 1, 'roster_revision' => 1, 'grading_policy_id' => DB::table('exam_classes')->where('id', $this->f['class'])->value('grading_policy_id'), 'calculation_version' => 'synthetic-v1', 'request_key' => '00000000-0000-4000-8000-000000000001', 'school_snapshot' => '{}', 'policy_snapshot' => '{}', 'input_manifest' => '{}', 'processed_by' => $this->admin->id]);
        $this->postJson($this->workflowUrl('symbols'), $this->payload(['current_symbol_id' => $first->id, 'symbol' => 'CORRECTED']))->assertConflict();
        $this->get($this->workflowUrl('workflow'))->assertOk()->assertDontSee('Save Symbol');
        $this->assertTrue($first->fresh()->is_current);
    }

    private function payload(array $changes = []): array
    {
        return array_replace(['expected_revision' => (int) DB::table('examinations')->where('id', $this->f['exam'])->value('revision'), 'participant_id' => ExamParticipant::value('id'), 'current_symbol_id' => (int) (ParticipantSymbol::where('is_current', true)->value('id') ?? 0), 'mode' => 'Manual', 'symbol' => ' sample-01 ', 'reason' => 'Confirmed synthetic symbol', 'confirmed' => 1], $changes);
    }

    public function test_manual_symbols_normalize_lock_year_and_permanently_retire_corrections(): void
    {
        $this->finalizeRoster();
        $this->post($this->workflowUrl('symbols'), $this->payload())->assertRedirect();
        $old = ParticipantSymbol::sole();
        $this->assertSame('SAMPLE-01', $old->symbol);
        $this->assertNotNull(DB::table('examinations')->where('id', $this->f['exam'])->value('symbol_year_locked_at'));
        $this->postJson($this->workflowUrl('symbols'), $this->payload(['current_symbol_id' => 0, 'symbol' => 'NEW']))->assertConflict();
        $this->post($this->workflowUrl('symbols'), $this->payload(['symbol' => 'sample-02']))->assertRedirect();
        $this->assertFalse($old->fresh()->is_current);
        $this->assertSame('Confirmed synthetic symbol', $old->fresh()->correction_reason);
        $this->postJson($this->workflowUrl('symbols'), $this->payload(['symbol' => 'SAMPLE-01']))->assertUnprocessable();
        foreach (['é', 'with space', str_repeat('A', 31)] as $bad) {
            $this->postJson($this->workflowUrl('symbols'), $this->payload(['symbol' => $bad]))->assertUnprocessable();
        }
        $this->assertDatabaseCount('participant_symbols', 2);
        $this->assertDatabaseHas('audit_events', ['action' => 'exam.symbol_corrected']);
    }

    public function test_automatic_sequence_skips_manual_reservations_and_rejects_backwards_or_exhausted_counters(): void
    {
        $this->finalizeRoster();
        $this->post($this->workflowUrl('symbols'), $this->payload(['symbol' => '2083000001']))->assertRedirect();
        $this->post($this->workflowUrl('symbols'), $this->payload(['mode' => 'Automatic', 'symbol' => null]))->assertRedirect();
        $this->assertDatabaseHas('participant_symbols', ['symbol' => '2083000002', 'allocation_mode' => 'Automatic', 'allocation_bs_year' => 2083, 'is_current' => 1]);
        $this->assertDatabaseHas('identifier_sequences', ['kind' => 'Symbol', 'scope_key' => 'bs:2083', 'next_number' => 3]);
        IdentifierSequence::where('kind', 'Symbol')->update(['next_number' => 1]);
        $this->postJson($this->workflowUrl('symbols'), $this->payload(['mode' => 'Automatic', 'symbol' => null]))->assertUnprocessable();
        IdentifierSequence::where('kind', 'Symbol')->update(['next_number' => 1000000]);
        $this->postJson($this->workflowUrl('symbols'), $this->payload(['mode' => 'Automatic', 'symbol' => null]))->assertUnprocessable();
        $this->assertDatabaseCount('participant_symbols', 2);
    }

    public function test_finalization_scope_audit_and_role_boundaries_fail_closed(): void
    {
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $this->postJson($this->workflowUrl('symbols'), $this->payload())->assertConflict();
        $this->post($this->workflowUrl(), $this->rosterPayload('finalize'))->assertRedirect();
        $this->postJson($this->workflowUrl('symbols'), $this->payload(['participant_id' => 999]))->assertNotFound();
        DB::unprepared("CREATE TRIGGER reject_symbol_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic symbol audit failure'");
        $this->postJson($this->workflowUrl('symbols'), $this->payload(['mode' => 'Automatic', 'symbol' => null]))->assertStatus(500);
        $this->assertDatabaseCount('participant_symbols', 0);
        $this->assertDatabaseCount('identifier_sequences', 0);
        $this->assertNull(DB::table('examinations')->where('id', $this->f['exam'])->value('symbol_year_locked_at'));
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->postJson($this->workflowUrl('symbols'), $this->payload())->assertForbidden();
    }
}
