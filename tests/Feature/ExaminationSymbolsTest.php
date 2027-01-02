<?php

namespace Tests\Feature;

use App\Models\ExamParticipant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationWorkflowTestCase;

class ExaminationSymbolsTest extends ExaminationWorkflowTestCase
{
    public function test_session_identity_survives_year_change_and_processed_history_blocks_correction(): void
    {
        $this->legacyFinalizedRoster();
        $this->post($this->workflowUrl('symbols'), $this->payload(['mode' => 'Automatic', 'symbol' => null]))->assertRedirect();
        $first = ExamParticipant::sole();
        $exam = DB::table('examinations')->insertGetId($this->examRow($this->f['session'], 'EXM000002', 'Another Exam'));
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $this->f['session'], $this->f['offering']) + ['roster_confirmed_by' => $this->admin->id, 'roster_confirmed_at' => now()]);
        DB::table('examinations')->where('id', $exam)->update(['symbol_bs_year' => 2084]);
        $p = ExamParticipant::sole();
        $other = ExamParticipant::forceCreate(array_replace($p->only(['class_id', 'student_id', 'enrollment_id', 'section_label', 'identity_snapshot', 'reason', 'recorded_by']), ['exam_id' => $exam, 'exam_class_id' => $class]));
        $this->post('/admin/examinations/'.$exam.'/classes/'.$class.'/symbols', $this->payload(['expected_revision' => 1, 'participant_id' => $other->id, 'mode' => 'Automatic', 'symbol' => null]))->assertRedirect();
        $this->assertDatabaseHas('exam_participants', ['id' => $other->id, 'symbol' => $first->symbol]);
        $this->assertDatabaseHas('school_profile', ['next_symbol' => 2]);
        $this->get($this->workflowUrl('workflow'))->assertOk()->assertDontSee('Save Symbol');
        $this->rejected(fn () => DB::table('exam_classes')->where('id', $this->f['class'])->update(['result_state' => 'Processed', 'revision' => 2, 'result_generation' => 1]), 1644, 'Complete class');
        DB::table('examinations')->where('id', $this->f['exam'])->update(['status' => 'Processing']);
        $this->postJson($this->workflowUrl('symbols'), $this->payload(['symbol' => 'CORRECTED']))->assertConflict();
        $this->get($this->workflowUrl('workflow'))->assertOk()->assertDontSee('Save Symbol');
        $this->assertSame($first->symbol, $first->fresh()->symbol);
        $this->assertSame($first->symbol, $other->fresh()->symbol);
    }

    // Simulate a finalized roster created before automatic allocation was introduced.
    private function legacyFinalizedRoster(): void
    {
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        DB::table('exam_classes')->where('id', $this->f['class'])->update([
            'roster_confirmed_by' => $this->admin->id, 'roster_confirmed_at' => now(),
        ]);
    }

    public function test_batch_recovery_is_revision_checked_and_idempotent(): void
    {
        $this->legacyFinalizedRoster();
        $this->get($this->workflowUrl('workflow'))->assertOk()->assertSee('Generate Missing Symbols')
            ->assertDontSee('>Status</th><th scope="col">Action</th>', false);
        $url = $this->workflowUrl('symbols');
        $request = ['action' => 'recover', 'expected_revision' => $this->rosterPayload()['expected_revision']];
        $this->postJson($url, $request + ['participant_id' => 1])->assertStatus(422);
        // Observe a second InnoDB writer at the actual allocation boundary.
        config(['database.connections.contender' => DB::connection()->getConfig()]);
        $blocked = false;
        DB::listen(function ($query) use (&$blocked): void {
            if ($blocked || ! str_starts_with($query->sql, 'insert into `session_symbols`')) {
                return;
            }
            $other = DB::connection('contender');
            $other->statement('SET SESSION innodb_lock_wait_timeout = 1');
            try {
                $other->table('school_profile')->where('id', 1)->lockForUpdate()->first();
                $this->fail('A competing allocator acquired the school counter.');
            } catch (QueryException $e) {
                $this->assertSame(1205, $e->errorInfo[1]);
                $blocked = true;
            } finally {
                DB::purge('contender');
            }
        });
        $this->post($url, $request)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($blocked);
        $this->assertSame('2083000001', ExamParticipant::sole()->symbol);
        $this->postJson($url, $request)->assertConflict();
        $revision = $this->rosterPayload()['expected_revision'];
        $this->post($url, ['action' => 'recover', 'expected_revision' => $revision])->assertRedirect();
        $this->assertSame($revision, $this->rosterPayload()['expected_revision']);
        $this->assertDatabaseCount('session_symbols', 1);
        $this->assertDatabaseHas('school_profile', ['next_symbol' => 2]);
        $this->get($this->workflowUrl('workflow'))->assertOk()->assertDontSee('Generate Missing Symbols');
    }

    public function test_recovery_requires_an_editable_exam(): void
    {
        $this->legacyFinalizedRoster();
        $data = ['action' => 'recover', 'expected_revision' => $this->rosterPayload()['expected_revision']];
        DB::table('examinations')->where('id', $this->f['exam'])->update(['status' => 'Processing']);
        $this->get($this->workflowUrl('workflow'))->assertOk()->assertSee('protected')->assertDontSee('Generate Missing Symbols');
        $this->postJson($this->workflowUrl('symbols'), $data)->assertConflict();
        $this->assertDatabaseCount('session_symbols', 0);
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->postJson($this->workflowUrl('symbols'), $data)->assertForbidden();
    }

    public function test_legacy_conflicts_block_recovery_without_changing_snapshots(): void
    {
        $this->legacyFinalizedRoster();
        $migration = require glob(database_path('migrations/*create_session_symbols.php'))[0];
        // Return only the empty disposable fixture to the previous schema.
        $migration->down();
        $participant = ExamParticipant::sole();
        foreach ([2, 3] as $i) {
            $exam = DB::table('examinations')->insertGetId($this->examRow($this->f['session'], 'EXM00000'.$i, 'Legacy '.$i));
            $class = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $this->f['session'], $this->f['offering']));
            ExamParticipant::forceCreate($participant->only([
                'class_id', 'student_id', 'enrollment_id', 'section_label', 'identity_snapshot', 'reason', 'recorded_by',
            ]) + [
                'exam_id' => $exam, 'exam_class_id' => $class, 'symbol' => 'OLD-'.$i,
                'allocation_mode' => 'Manual', 'allocated_by' => $this->admin->id, 'allocated_at' => now(),
            ]);
        }
        $migration->up();
        $this->assertDatabaseCount('session_symbols', 0);
        $this->postJson($this->workflowUrl('symbols'), [
            'action' => 'recover', 'expected_revision' => $this->rosterPayload()['expected_revision'],
        ])->assertUnprocessable()->assertJsonValidationErrors('symbol');
        $this->assertSame([null, 'OLD-2', 'OLD-3'], ExamParticipant::orderBy('id')->pluck('symbol')->all());
        $this->assertDatabaseHas('school_profile', ['next_symbol' => 1]);
    }

    public function test_a_new_session_uses_a_new_number_even_for_the_same_year_prefix(): void
    {
        $this->finalizeRoster();
        $session = $this->academicSession('2084');
        [$offering, $cohort] = $this->scope($session, 'Class 10');
        DB::table('enrollments')->insert($this->enrollmentRow($session, $offering, $cohort, $this->f['student'], $this->admin->id) + ['status' => 'Active']);
        $exam = DB::table('examinations')->insertGetId($this->examRow($session, 'EXM000002', 'New Session'));
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $session, $offering));
        $subject = $this->subject($offering, 'MATH-10', 'Compulsory');
        DB::table('exam_subjects')->insert($this->examSubjectRow($class, $offering, $subject));
        $this->f = array_replace($this->f, compact('session', 'offering', 'cohort', 'exam', 'class'));
        $this->finalizeRoster(false);
        $this->assertSame(['2083000001', '2083000002'], ExamParticipant::orderBy('id')->pluck('symbol')->all());
        $this->assertDatabaseCount('session_symbols', 2);
    }

    public function test_changed_class_and_section_snapshots_and_recovery_use_a_single_student_session_key(): void
    {
        $this->legacyFinalizedRoster();
        $p = ExamParticipant::sole();
        // Enrollment is unique per student/session. Historical display values
        // can differ between snapshots without changing the enrollment keys.
        $offering = $p->class_id;
        $exam = DB::table('examinations')->insertGetId($this->examRow($this->f['session'], 'EXM000002', 'Later Exam'));
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $this->f['session'], $offering) + [
            'roster_confirmed_by' => $this->admin->id, 'roster_confirmed_at' => now(),
        ]);
        $other = ExamParticipant::forceCreate($p->only([
            'student_id', 'reason', 'recorded_by', 'enrollment_id', 'section_label',
        ]) + [
            'exam_id' => $exam, 'exam_class_id' => $class, 'class_id' => $offering,
            'identity_snapshot' => array_replace($p->identity_snapshot, ['class' => 'Class 10', 'section' => 'B']),
        ]);
        $this->post('/admin/examinations/'.$exam.'/classes/'.$class.'/symbols', ['expected_revision' => 1, 'action' => 'recover'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post($this->workflowUrl('symbols'), ['expected_revision' => $this->rosterPayload()['expected_revision'], 'action' => 'recover'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($other->fresh()->symbol);
        $this->assertSame($other->fresh()->symbol, $p->fresh()->symbol);
        $this->assertDatabaseCount('session_symbols', 1);
    }

    public function test_partial_recovery_preserves_the_previously_issued_symbol_and_its_audit_metadata(): void
    {
        $student = $this->student('ST000002');
        DB::table('enrollments')->insert($this->enrollmentRow(
            $this->f['session'], $this->f['offering'], $this->f['cohort'], $student, $this->admin->id
        ) + ['status' => 'Active']);
        $this->legacyFinalizedRoster();
        $this->post($this->workflowUrl('symbols'), $this->payload())->assertRedirect()->assertSessionHasNoErrors();
        $saved = ExamParticipant::whereNotNull('symbol')->sole();
        $this->post($this->workflowUrl('symbols'), [
            'action' => 'recover', 'expected_revision' => $this->rosterPayload()['expected_revision'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($saved->getRawOriginal(), $saved->fresh()->getRawOriginal());
        $this->assertSame(['SAMPLE-01', '2083000001'], ExamParticipant::orderBy('id')->pluck('symbol')->all());
    }

    public function test_mid_batch_exhaustion_rolls_back_applicability_and_previous_assignments(): void
    {
        $student = $this->student('ST000002');
        DB::table('enrollments')->insert($this->enrollmentRow(
            $this->f['session'], $this->f['offering'], $this->f['cohort'], $student, $this->admin->id
        ) + ['status' => 'Active']);
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        DB::table('school_profile')->update(['next_symbol' => 999999]);
        $this->postJson($this->workflowUrl(), $this->rosterPayload('finalize'))->assertUnprocessable();
        $this->assertDatabaseCount('session_symbols', 0);
        $this->assertDatabaseCount('marks', 0);
        $this->assertSame(2, ExamParticipant::whereNull('symbol')->count());
        $this->assertDatabaseHas('school_profile', ['next_symbol' => 999999]);
        $this->assertDatabaseMissing('audit_events', ['action' => 'exam.symbol_allocated']);
        $this->assertDatabaseHas('exam_classes', ['id' => $this->f['class'], 'roster_confirmed_at' => null]);
    }

    private function payload(array $changes = []): array
    {
        return array_replace(['expected_revision' => (int) DB::table('examinations')->where('id', $this->f['exam'])->value('revision'), 'participant_id' => ExamParticipant::value('id'), 'mode' => 'Manual', 'symbol' => ' sample-01 ', 'reason' => 'Confirmed synthetic symbol', 'confirmed' => 1], $changes);
    }

    public function test_manual_symbols_normalize_lock_year_and_reject_reallocation(): void
    {
        $this->legacyFinalizedRoster();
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
        $this->legacyFinalizedRoster();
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
        $this->postJson($url, $this->payload($data + ['symbol' => 'DIFFERENT']))->assertUnprocessable();
        $this->post($url, $this->payload($data + ['mode' => 'Automatic', 'symbol' => null]))->assertRedirect();
        $this->assertSame('2083000001', $other->fresh()->symbol);
        $this->assertDatabaseHas('school_profile', ['next_symbol' => 1]);
        DB::table('school_profile')->update(['next_symbol' => 2]);
        $this->rejected(fn () => DB::table('school_profile')->update(['next_symbol' => 1]), 1644, 'decrease');
    }

    public function test_finalization_allocation_rolls_back_on_audit_failure_or_exhaustion(): void
    {
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $this->postJson($this->workflowUrl('symbols'), $this->payload())->assertConflict();
        DB::unprepared("CREATE TRIGGER reject_symbol_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic symbol audit failure'");
        $this->postJson($this->workflowUrl(), $this->rosterPayload('finalize'))->assertStatus(500);
        $this->assertDatabaseCount('session_symbols', 0);
        $this->assertNull(ExamParticipant::sole()->symbol);
        $this->assertNull(DB::table('exam_classes')->where('id', $this->f['class'])->value('roster_confirmed_at'));
        $this->assertDatabaseHas('school_profile', ['next_symbol' => 1]);
        $this->assertNull(DB::table('examinations')->where('id', $this->f['exam'])->value('symbol_year_locked_at'));
        DB::unprepared('DROP TRIGGER reject_symbol_audit');
        DB::table('school_profile')->update(['next_symbol' => 1000000]);
        $this->postJson($this->workflowUrl(), $this->rosterPayload('finalize'))->assertUnprocessable();
        $this->assertNull(ExamParticipant::sole()->symbol);
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->postJson($this->workflowUrl(), $this->rosterPayload('finalize'))->assertForbidden();
    }
}
