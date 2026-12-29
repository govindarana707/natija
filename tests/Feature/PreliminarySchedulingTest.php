<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Services\Examinations\ExaminationRoster;
use App\Services\Examinations\ExaminationScheduling;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationWorkflowTestCase;

class PreliminarySchedulingTest extends ExaminationWorkflowTestCase
{
    private function slot(int $subject, string $start, string $end, int $revision = 0): array
    {
        return ['expected_revision' => Examination::find($this->f['exam'])->revision, 'schedule_revision' => $revision, 'exam_subject_id' => $subject, 'starts_at' => '2026-07-15T'.$start, 'ends_at' => '2026-07-15T'.$end, 'reason' => 'Reviewed preliminary schedule', 'confirmed' => 1];
    }

    public function test_all_class_configuration_precedes_the_first_roster_lock(): void
    {
        [$offering] = $this->scope($this->f['session'], 'Class 10');
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($this->f['exam'], $this->f['session'], $offering));
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertConflict();
        $this->assertDatabaseCount('exam_participants', 0);
        $this->assertNull(Examination::find($this->f['exam'])->configuration_locked_at);
        $subject = $this->subjectOffering($offering, 'SECOND', 'Compulsory');
        DB::table('exam_subjects')->insert($this->examSubjectRow($class, $offering, $subject));
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $this->assertDatabaseCount('exam_participants', 1);
        $this->assertNotNull(Examination::find($this->f['exam'])->configuration_locked_at);
    }

    public function test_preliminary_conflicts_and_atomic_finalization_revalidation(): void
    {
        $source = $this->subjectOffering($this->f['offering'], 'SECOND', 'Compulsory');
        $second = DB::table('exam_subjects')->insertGetId($this->examSubjectRow($this->f['class'], $this->f['offering'], $source));
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $this->get('/admin/examinations/'.$this->f['exam'].'/classes/'.$this->f['class'].'/workflow')->assertOk()->assertSee('Save Schedule');
        $this->post($this->workflowUrl(), $this->rosterPayload('finalize'))->assertConflict();
        $this->post($this->workflowUrl('schedule'), $this->slot($this->f['examSubject'], '09:00:00', '10:00:00'))->assertRedirect();
        $this->post($this->workflowUrl('schedule'), $this->slot($second, '09:30:00', '10:30:00'))->assertSessionHasErrors('schedule');
        $this->post($this->workflowUrl('schedule'), $this->slot($second, '10:00:00', '11:00:00'))->assertRedirect();
        DB::table('enrollments')->where('id', $this->f['enrollment'])->update(['starts_on' => '2026-07-16']);
        $this->post($this->workflowUrl(), $this->rosterPayload('finalize'))->assertSessionHasErrors('roster');
        DB::table('enrollments')->where('id', $this->f['enrollment'])->update(['starts_on' => '2026-04-15']);
        DB::table('exam_schedules')->where('exam_subject_id', $second)->update(['starts_at' => '2026-07-15 03:45:00']);
        $this->post($this->workflowUrl(), $this->rosterPayload('finalize'))->assertConflict();
        $this->assertDatabaseCount('participant_subjects', 0);
        $this->assertDatabaseHas('exam_classes', ['id' => $this->f['class'], 'roster_confirmed_at' => null]);
        DB::table('exam_schedules')->where('exam_subject_id', $second)->update(['starts_at' => '2026-07-15 04:15:00']);
        $this->post($this->workflowUrl(), $this->rosterPayload('finalize'))->assertRedirect();
        $this->assertDatabaseCount('participant_subjects', 2);
        $this->post($this->workflowUrl('schedule'), array_replace($this->slot($second, '10:00:00', '11:00:00', 1), ['expected_revision' => 1]))->assertConflict();
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->post($this->workflowUrl('schedule'), $this->slot($second, '10:00:00', '11:00:00', 1))->assertForbidden();
    }

    public function test_cross_examination_preliminary_conflicts_use_eligible_students(): void
    {
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        $this->post($this->workflowUrl('schedule'), $this->slot($this->f['examSubject'], '09:00:00', '10:00:00'))->assertRedirect();
        $exam = DB::table('examinations')->insertGetId($this->examRow($this->f['session'], 'EXM000002', 'Other examination'));
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $this->f['session'], $this->f['offering']));
        $subject = DB::table('exam_subjects')->insertGetId($this->examSubjectRow($class, $this->f['offering'], $this->f['subject']));
        app(ExaminationRoster::class)->apply($this->admin->id, 1, $exam, $class, ['action' => 'prepare', 'expected_revision' => 1, 'roster_revision' => 1, 'reason' => 'Other prepared scope', 'confirmed' => 1]);
        try {
            app(ExaminationScheduling::class)->save($this->admin->id, 1, $exam, $class, ['expected_revision' => 2, 'schedule_revision' => 0, 'exam_subject_id' => $subject, 'starts_at' => '2026-07-15T09:30:00', 'ends_at' => '2026-07-15T10:30:00', 'reason' => 'Conflicting preliminary scope']);
            $this->fail('Cross-examination conflict expected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('schedule', $e->errors());
        }
        $this->assertDatabaseCount('exam_schedules', 1);
        $this->assertDatabaseCount('participant_subjects', 0);
    }
}
