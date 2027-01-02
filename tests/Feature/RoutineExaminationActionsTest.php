<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\ExamParticipant;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExaminationWorkflowTestCase;

class RoutineExaminationActionsTest extends ExaminationWorkflowTestCase
{
    public function test_routine_actions_use_server_reasons_and_exceptions_require_manual_reasons(): void
    {
        $prepare = $this->rosterPayload();
        unset($prepare['reason'], $prepare['confirmed']);
        $this->post($this->workflowUrl(), $prepare)->assertRedirect()->assertSessionHasNoErrors();
        $participant = ExamParticipant::sole();
        $this->assertSame('Prepared eligible participants from enrollment records.', $participant->reason);

        foreach (['exclude', 'restore'] as $action) {
            $payload = $this->rosterPayload($action, ['participant_id' => $participant->id]);
            unset($payload['reason']);
            $this->postJson($this->workflowUrl(), $payload)->assertUnprocessable()->assertJsonValidationErrors('reason');
            $payload['reason'] = 'Approved synthetic '.$action;
            $this->post($this->workflowUrl(), $payload)->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($payload['reason'], $participant->fresh()->reason);
        }

        $schedule = [
            'expected_revision' => $this->rosterPayload()['expected_revision'],
            'schedule_revision' => 0,
            'exam_subject_id' => $this->f['examSubject'],
            'starts_at' => '2026-07-15T10:00:00',
            'ends_at' => '2026-07-15T11:00:00',
        ];
        $this->post($this->workflowUrl('schedule'), $schedule)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Created subject examination schedule.', AuditEvent::where('action', 'exam.schedule_saved')->latest('id')->firstOrFail()->after_data['reason']);
        $schedule['expected_revision'] = $this->rosterPayload()['expected_revision'];
        $schedule['schedule_revision'] = 1;
        $schedule['ends_at'] = '2026-07-15T12:00:00';
        $schedule['reason'] = 'Ignored legacy routine reason';
        $this->post($this->workflowUrl('schedule'), $schedule)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Updated subject examination schedule.', AuditEvent::where('action', 'exam.schedule_saved')->latest('id')->firstOrFail()->after_data['reason']);

        $finalize = $this->rosterPayload('finalize');
        unset($finalize['reason'], $finalize['confirmed']);
        $this->postJson($this->workflowUrl(), $finalize)->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $finalize['confirmed'] = 1;
        $this->post($this->workflowUrl(), $finalize)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Finalized participants and their subject applicability.', AuditEvent::where('action', 'exam.roster_finalize')->latest('id')->firstOrFail()->after_data['reason']);
        $this->assertNotNull(DB::table('exam_classes')->where('id', $this->f['class'])->value('roster_confirmed_at'));
    }
}
