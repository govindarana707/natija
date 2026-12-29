<?php

namespace Tests\Feature;

use App\Models\ExamParticipant;
use App\Services\Examinations\ProvisionInitialGradingPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationWorkflowTestCase;

class ExaminationLifecycleTest extends ExaminationWorkflowTestCase
{
    private function expected(): int
    {
        return (int) DB::table('examinations')->where('id', $this->f['exam'])->value('revision');
    }

    private function target(string $target, array $changes = []): array
    {
        return array_replace(['expected_revision' => $this->expected(), 'target' => $target, 'reason' => 'Explicit synthetic lifecycle', 'confirmed' => 1], $changes);
    }

    private function url(): string
    {
        return '/admin/examinations/'.$this->f['exam'].'/transition';
    }

    private function ready(bool $allocate = true): void
    {
        $this->finalizeRoster();
        $policy = app(ProvisionInitialGradingPolicy::class)->provision($this->admin->id, 1, 'Explicit test fixture');
        DB::table('exam_classes')->where('id', $this->f['class'])->update(['grading_policy_id' => $policy->id]);
        if ($allocate) {
            $this->post($this->workflowUrl('symbols'), ['expected_revision' => $this->expected(), 'participant_id' => ExamParticipant::sole()->id, 'mode' => 'Automatic', 'reason' => 'Synthetic symbol', 'confirmed' => 1])->assertRedirect();
        }
        $this->post($this->workflowUrl('schedule'), ['expected_revision' => $this->expected(), 'schedule_revision' => 1, 'exam_subject_id' => $this->f['examSubject'], 'starts_at' => '2026-07-15T10:00:00', 'ends_at' => '2026-07-15T11:00:00', 'reason' => 'Synthetic schedule', 'confirmed' => 1])->assertRedirect();
    }

    public function test_explicit_forward_transitions_respect_kathmandu_date_and_last_interval_boundaries(): void
    {
        $this->ready();
        $this->travelTo(CarbonImmutable::parse('2026-06-30 18:14:59', 'UTC'));
        $this->get('/admin/examinations/'.$this->f['exam'])->assertOk()->assertSee('Confirm Transition');
        $this->post($this->url(), $this->target('Scheduled'))->assertRedirect();
        $this->postJson($this->url(), $this->target('In Progress'))->assertUnprocessable();
        $this->travelTo(CarbonImmutable::parse('2026-06-30 18:15:00', 'UTC'));
        $this->assertDatabaseHas('examinations', ['id' => $this->f['exam'], 'status' => 'Scheduled']);
        $this->post($this->url(), $this->target('In Progress'))->assertRedirect();
        $this->postJson($this->url(), $this->target('Marks Entry'))->assertUnprocessable();
        $this->travelTo(CarbonImmutable::parse('2026-07-15 03:15:00', 'UTC'));
        $this->postJson($this->url(), $this->target('Marks Entry'))->assertUnprocessable();
        $this->travelTo(CarbonImmutable::parse('2026-07-15 05:15:00', 'UTC'));
        $this->post($this->url(), $this->target('Marks Entry'))->assertRedirect();
        $this->postJson($this->url(), $this->target('Processing'))->assertUnprocessable();
        $this->postJson($this->url(), $this->target('Archived'))->assertUnprocessable()->assertJsonValidationErrors(['backup_confirmed', 'backup_reference']);
        $this->postJson($this->url(), $this->target('Archived', ['backup_confirmed' => 1, 'backup_reference' => 'DS06-TEST']))->assertConflict();
        foreach (['Completed', 'Draft'] as $target) {
            $this->postJson($this->url(), $this->target($target))->assertConflict();
        }
        $this->assertDatabaseHas('examinations', ['id' => $this->f['exam'], 'status' => 'Marks Entry']);
        $this->assertSame(3, DB::table('audit_events')->where('action', 'exam.transitioned')->count());
    }

    public function test_incomplete_readiness_missing_symbols_and_invalid_schedule_block_scheduling(): void
    {
        $this->postJson($this->url(), $this->target('Scheduled'))->assertUnprocessable();
        $this->ready(false);
        $this->postJson($this->url(), $this->target('Scheduled'))->assertUnprocessable();
        $this->post($this->workflowUrl('symbols'), ['expected_revision' => $this->expected(), 'participant_id' => ExamParticipant::sole()->id, 'mode' => 'Automatic', 'reason' => 'Synthetic replacement', 'confirmed' => 1])->assertRedirect();
        DB::table('exam_subjects')->whereNotNull('starts_at')->update(['ends_at' => '2026-07-16 00:00:00']);
        $this->postJson($this->url(), $this->target('Scheduled'))->assertUnprocessable();
        $this->assertDatabaseHas('examinations', ['id' => $this->f['exam'], 'status' => 'Draft']);
    }

    public function test_revision_confirmation_authorization_and_audit_rollback(): void
    {
        $this->ready();
        $this->postJson($this->url(), $this->target('Scheduled', ['confirmed' => 0]))->assertUnprocessable();
        $this->postJson($this->url(), $this->target('Scheduled', ['expected_revision' => 999]))->assertConflict();
        $this->postJson($this->url(), $this->target('Marks Entry'))->assertConflict();
        DB::unprepared("CREATE TRIGGER reject_exam_transition_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic transition audit failure'");
        $revision = $this->expected();
        $this->postJson($this->url(), $this->target('Scheduled'))->assertStatus(500);
        $this->assertSame($revision, $this->expected());
        $this->assertDatabaseHas('examinations', ['id' => $this->f['exam'], 'status' => 'Draft']);
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->postJson($this->url(), $this->target('Scheduled'))->assertForbidden();
    }
}
