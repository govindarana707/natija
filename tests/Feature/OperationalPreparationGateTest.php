<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Services\Examinations\ExaminationSymbols;
use App\Services\Examinations\OperationalPreparationGate;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExaminationWorkflowTestCase;

class OperationalPreparationGateTest extends ExaminationWorkflowTestCase
{
    private function blocked(?Examination $exam): void
    {
        try {
            app(OperationalPreparationGate::class)->check($exam);
            $this->fail('Approval gate missing');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('configuration', $error->getMessage());
        }
    }

    public function test_multiclass_preparation_cannot_reach_first_finalization(): void
    {
        [$offering] = $this->scope($this->f['session'], 'Class 10');
        DB::table('exam_classes')->insert($this->examClassRow($this->f['exam'], $this->f['session'], $offering));
        $this->blocked(null);
        $this->blocked(Examination::findOrFail($this->f['exam']));
        $this->assertDatabaseCount('exam_participants', 0);
        $this->assertSame(0, DB::table('exam_classes')->whereNotNull('roster_confirmed_at')->count());
        $this->assertNull(Examination::findOrFail($this->f['exam'])->configuration_locked_at);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_partial_locked_recovery_preserves_seven_participants_symbols_and_applicability(): void
    {
        foreach (range(2, 7) as $number) {
            $id = $this->student('ST'.str_pad((string) $number, 6, '0', STR_PAD_LEFT));
            DB::table('enrollments')->insert($this->enrollmentRow($this->f['session'], $this->f['offering'], $this->f['cohort'], $id, $this->admin->id) + ['status' => 'Active']);
        }
        foreach (range(2, 5) as $number) {
            $subject = $this->subjectOffering($this->f['offering'], 'EXTRA-'.$number, 'Compulsory');
            DB::table('exam_subjects')->insert($this->examSubjectRow($this->f['class'], $this->f['offering'], $subject));
        }
        $this->finalizeRoster();
        foreach (DB::table('exam_participants')->pluck('id') as $id) {
            app(ExaminationSymbols::class)->allocate($this->admin->id, 1, $this->f['exam'], $this->f['class'], ['expected_revision' => Examination::find($this->f['exam'])->revision, 'participant_id' => $id, 'current_symbol_id' => 0, 'mode' => 'Automatic', 'reason' => 'Isolated preserved symbol']);
        }
        // Simulate the historical pre-amendment partial configuration, never a live recovery write.
        [$other] = $this->scope($this->f['session'], 'Class 10');
        DB::table('exam_classes')->insert($this->examClassRow($this->f['exam'], $this->f['session'], $other));
        $tables = ['examinations', 'exam_classes', 'exam_subjects', 'exam_participants', 'participant_symbols', 'participant_subjects', 'identifier_sequences', 'audit_events'];
        $snapshot = fn () => collect($tables)->mapWithKeys(fn ($t) => [$t => DB::table($t)->orderBy('id')->get()->toJson()])->all();
        $before = $snapshot();
        $this->blocked(Examination::findOrFail($this->f['exam']));
        $this->assertSame($before, $snapshot());
        $this->assertDatabaseCount('exam_participants', 7);
        $this->assertDatabaseCount('participant_symbols', 7);
        $this->assertDatabaseCount('participant_subjects', 35);
    }
}
