<?php

namespace Tests\Feature;

use App\Models\ExamParticipant;
use App\Services\Results\GradingRegistry;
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
        return array_replace(['expected_revision' => $this->expected(), 'target' => $target], $changes);
    }

    private function url(): string
    {
        return '/admin/examinations/'.$this->f['exam'].'/transition';
    }

    private function ready(): void
    {
        $this->finalizeRoster();
        DB::table('exam_classes')->where('id', $this->f['class'])->update(['grading_version' => GradingRegistry::VERSION]);
        $this->assertNotNull(ExamParticipant::sole()->symbol);
        $this->post($this->workflowUrl('schedule'), ['expected_revision' => $this->expected(), 'schedule_revision' => 1, 'exam_subject_id' => $this->f['examSubject'], 'starts_at' => '2026-07-15T10:00:00', 'ends_at' => '2026-07-15T11:00:00'])->assertRedirect();
    }

    public function test_explicit_forward_transitions_respect_kathmandu_date_and_last_interval_boundaries(): void
    {
        $this->ready();
        $this->travelTo(CarbonImmutable::parse('2026-06-30 18:14:59', 'UTC'));
        $overview = '/admin/examinations/'.$this->f['exam'];
        $this->get($overview)->assertOk()->assertSee('Schedule Examination')->assertSee('aria-current="step"', false)
            ->assertDontSee('Confirm Transition')->assertDontSee('name="reason"', false)
            ->assertDontSee('name="confirmed"', false)->assertDontSee('Start Examination');
        $this->post($this->url(), $this->target('Scheduled'))->assertRedirect();
        $this->postJson($this->url(), $this->target('In Progress'))->assertUnprocessable();
        $this->get($overview)->assertOk()->assertSee('start date')->assertDontSee('Start Examination');
        $this->travelTo(CarbonImmutable::parse('2026-06-30 18:15:00', 'UTC'));
        $this->assertDatabaseHas('examinations', ['id' => $this->f['exam'], 'status' => 'Scheduled']);
        $this->get($overview)->assertOk()->assertSee('Start Examination');
        $this->post($this->url(), $this->target('In Progress'))->assertRedirect();
        $this->postJson($this->url(), $this->target('Marks Entry'))->assertUnprocessable();
        $this->travelTo(CarbonImmutable::parse('2026-07-15 03:15:00', 'UTC'));
        $this->get($overview)->assertOk()->assertSee('must finish')->assertDontSee('Open Marks Entry');
        $this->postJson($this->url(), $this->target('Marks Entry'))->assertUnprocessable();
        $this->travelTo(CarbonImmutable::parse('2026-07-15 05:15:00', 'UTC'));
        $this->get($overview)->assertOk()->assertSee('Open Marks Entry');
        $this->post($this->url(), $this->target('Marks Entry'))->assertRedirect();
        $this->get($overview)->assertOk()->assertDontSee('Start Processing')->assertSee('verification');
        $this->postJson($this->url(), $this->target('Processing'))->assertUnprocessable();
        $this->postJson($this->url(), $this->target('Archived'))->assertUnprocessable()->assertJsonValidationErrors(['backup_confirmed', 'backup_reference']);
        $this->postJson($this->url(), $this->target('Archived', ['backup_confirmed' => 1, 'backup_reference' => 'DS06-TEST']))->assertConflict();
        foreach (['Completed', 'Draft'] as $target) {
            $this->postJson($this->url(), $this->target($target))->assertConflict();
        }
        $this->assertDatabaseHas('examinations', ['id' => $this->f['exam'], 'status' => 'Marks Entry']);
        $this->assertSame(3, DB::table('audit_events')->where('action', 'exam.transitioned')->count());
        $this->assertDatabaseHas('audit_events', [
            'action' => 'exam.transitioned', 'after_data->from' => 'Draft', 'after_data->to' => 'Scheduled',
            'after_data->reason' => 'Schedule Examination requested by administrator. Readiness checks passed.',
        ]);
    }

    public function test_incomplete_readiness_and_invalid_schedule_block_scheduling(): void
    {
        $this->get('/admin/examinations/'.$this->f['exam'])->assertOk()
            ->assertSee('Finalize the configured examination rosters first.')->assertDontSee('Schedule Examination');
        $this->postJson($this->url(), $this->target('Scheduled'))->assertUnprocessable();
        $this->ready();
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
