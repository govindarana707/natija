<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\ExamParticipant;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExaminationWorkflowTestCase;

class AutomaticParticipantSymbolsTest extends ExaminationWorkflowTestCase
{
    public function test_finalization_allocates_only_missing_included_symbols_and_skips_reservations(): void
    {
        foreach (['ST000002', 'ST000003', 'ST000004'] as $code) {
            $student = $this->student($code);
            DB::table('enrollments')->insert($this->enrollmentRow(
                $this->f['session'], $this->f['offering'], $this->f['cohort'], $student, $this->admin->id
            ) + ['status' => 'Active']);
        }
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $participants = ExamParticipant::orderBy('student_id')->get();
        $this->assertCount(4, $participants);
        // A previously allocated symbol is permanent and must be skipped by the sequence.
        DB::table('session_symbols')->insert([
            'session_id' => $this->f['session'], 'student_id' => $participants[0]->student_id, 'symbol' => '2083000001',
        ]);
        $participants[0]->forceFill(['symbol' => '2083000001', 'allocation_mode' => 'Manual',
            'allocated_by' => $this->admin->id, 'allocated_at' => now()])->save();
        DB::table('examinations')->where('id', $this->f['exam'])->update(['symbol_year_locked_at' => now()]);
        $this->post($this->workflowUrl(), $this->rosterPayload('exclude', ['participant_id' => $participants[3]->id]))->assertRedirect();
        $this->get($this->workflowUrl('workflow'))->assertOk()->assertSee('Pending')
            ->assertDontSee('Allocate symbol');
        $this->post($this->workflowUrl(), $this->rosterPayload('finalize'))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['2083000001', '2083000002', '2083000003', null],
            ExamParticipant::orderBy('student_id')->pluck('symbol')->all());
        $this->assertDatabaseHas('school_profile', ['next_symbol' => 4]);
        $this->assertSame(2, AuditEvent::where('action', 'exam.symbol_allocated')->count());
        $this->get($this->workflowUrl('workflow'))->assertOk()->assertSee('2083000002');
    }

    public function test_schedule_modal_accepts_local_date_and_time_and_preserves_cross_day_intervals(): void
    {
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $this->get($this->workflowUrl('workflow'))->assertOk()
            ->assertSee('id="schedule-editor"', false)->assertSee('name="exam_date"', false)
            ->assertDontSee('<details class="exam-schedule-editor">', false);
        $payload = [
            'expected_revision' => $this->rosterPayload()['expected_revision'], 'schedule_revision' => 0,
            'exam_subject_id' => $this->f['examSubject'], 'exam_date' => '2026-07-14',
            'end_date' => '2026-07-15', 'start_time' => '23:00', 'end_time' => '01:00', 'location' => 'Synthetic hall',
        ];
        $this->post($this->workflowUrl('schedule'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('exam_subjects', ['id' => $this->f['examSubject'],
            'starts_at' => '2026-07-14 17:15:00', 'ends_at' => '2026-07-14 19:15:00']);
        $payload['expected_revision'] = $this->rosterPayload()['expected_revision'];
        $payload['schedule_revision'] = 1;
        $payload['end_date'] = '2026-07-14';
        $this->postJson($this->workflowUrl('schedule'), $payload)->assertUnprocessable();
    }
}
