<?php

namespace Tests\Support;

use App\Models\MarksBatch;
use App\Models\ParticipantSubject;
use App\Services\Examinations\ProvisionInitialGradingPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

abstract class ResultWorkflowTestCase extends ExaminationWorkflowTestCase
{
    protected array $resultSubjects = [];

    protected array $resultCohorts = [];

    protected function prepareResultSource(bool $verifyAll = true): void
    {
        $policy = app(ProvisionInitialGradingPolicy::class)->provision($this->admin->id, 1, 'Explicit isolated result fixture');
        $classMaster = DB::table('classes')->insertGetId(['name' => 'Class 10', 'name_normalized' => 'class 10']);
        $offering = DB::table('class_offerings')->insertGetId(['session_id' => $this->f['session'], 'class_id' => $classMaster, 'section_mode' => 'Sectioned']);
        foreach (['A', 'B'] as $name) {
            $section = DB::table('sections')->insertGetId(['name' => $name, 'name_normalized' => strtolower($name)]);
            $this->resultCohorts[] = DB::table('cohorts')->insertGetId(['class_offering_id' => $offering, 'section_id' => $section]);
        }
        $exam = DB::table('examinations')->insertGetId($this->examRow($this->f['session'], 'EXM000002', 'Result Test Examination'));
        $class = DB::table('exam_classes')->insertGetId(['exam_id' => $exam, 'session_id' => $this->f['session'], 'class_offering_id' => $offering, 'grading_policy_id' => $policy->id]);
        foreach (['MATH', 'SCI'] as $i => $code) {
            $course = $this->subjectOffering($offering, $code, 'Compulsory');
            $this->resultSubjects[] = DB::table('exam_subjects')->insertGetId(['exam_class_id' => $class, 'class_offering_id' => $offering, 'subject_offering_id' => $course, 'code_snapshot' => $code, 'name_snapshot' => $code.' Synthetic Subject', 'requirement_kind' => 'Compulsory', 'credit_hours' => $i === 0 ? '4.00' : '1.00', 'theory_max' => '100.00', 'theory_pass' => '35.00']);
        }
        foreach (range(0, 3) as $n) {
            $student = $this->student('ST'.str_pad((string) ($n + 2), 6, '0', STR_PAD_LEFT));
            $cohort = $this->resultCohorts[$n % 2];
            DB::table('enrollments')->insert($this->enrollmentRow($this->f['session'], $offering, $cohort, $student, $this->admin->id) + ['status' => 'Active']);
        }
        $this->f = array_replace($this->f, ['offering' => $offering, 'cohort' => $this->resultCohorts[0], 'exam' => $exam, 'class' => $class, 'examSubject' => $this->resultSubjects[0]]);
        $this->finalizeRoster();
        foreach (DB::table('exam_participants')->where('exam_id', $exam)->pluck('id') as $participant) {
            $this->post($this->workflowUrl('symbols'), ['expected_revision' => $this->examRevision(), 'participant_id' => $participant, 'current_symbol_id' => 0, 'mode' => 'Automatic', 'reason' => 'Isolated symbol', 'confirmed' => 1])->assertRedirect();
        }
        foreach ($this->resultSubjects as $n => $subject) {
            $hour = 10 + $n;
            $this->post($this->workflowUrl('schedule'), ['expected_revision' => $this->examRevision(), 'schedule_revision' => (int) DB::table('exam_schedules')->where('exam_subject_id', $subject)->value('revision'), 'exam_subject_id' => $subject, 'starts_at' => '2026-07-15T'.$hour.':00:00', 'ends_at' => '2026-07-15T'.($hour + 1).':00:00', 'reason' => 'Isolated schedule', 'confirmed' => 1])->assertRedirect();
        }
        $this->travelTo(CarbonImmutable::parse('2026-07-15 06:15:00', 'UTC'));
        foreach (['Scheduled', 'In Progress', 'Marks Entry'] as $target) {
            $this->post('/admin/examinations/'.$exam.'/transition', ['expected_revision' => $this->examRevision(), 'target' => $target, 'reason' => 'Isolated transition', 'confirmed' => 1])->assertRedirect();
        }
        $scores = ['ST000002' => ['90.00', '80.00'], 'ST000003' => ['90.00', '80.00'], 'ST000004' => ['34.00', '100.00'], 'ST000005' => ['75.00', '65.00']];
        foreach ($this->resultSubjects as $i => $subject) {
            foreach ($this->resultCohorts as $cohort) {
                $rows = [];
                foreach (ParticipantSubject::where('exam_subject_id', $subject)->where('cohort_id', $cohort)->with('participant')->get() as $ps) {
                    $code = $ps->participant->identity_snapshot['student_code'];
                    $rows[] = ['participant_subject_id' => $ps->id, 'expected_revision' => 0, 'theory_mark' => $scores[$code][$i], 'practical_mark' => null, 'theory_absent' => false, 'practical_absent' => false];
                }
                $this->post('/admin/marks-entry', $this->batchScope($subject, $cohort) + ['action' => 'save', 'rows' => $rows])->assertRedirect();
                $this->post('/admin/marks-entry', $this->batchScope($subject, $cohort) + ['action' => 'submit', 'confirmed' => 1])->assertRedirect();
                $batch = MarksBatch::where('exam_subject_id', $subject)->where('cohort_id', $cohort)->sole();
                if ($verifyAll || ! ($i === 1 && $cohort === $this->resultCohorts[1])) {
                    $this->post('/admin/marks-entry', $this->batchScope($subject, $cohort) + ['action' => 'verify', 'submission_id' => $batch->current_submission_id, 'reason' => 'Verified isolated source', 'confirmed' => 1])->assertRedirect();
                }
            }
        }
    }

    protected function examRevision(): int
    {
        return (int) DB::table('examinations')->where('id', $this->f['exam'])->value('revision');
    }

    protected function batchScope(int $subject, int $cohort): array
    {
        $class = DB::table('exam_classes')->where('id', $this->f['class'])->first();

        return ['exam_id' => $this->f['exam'], 'class_offering_id' => $this->f['offering'], 'cohort_id' => $cohort, 'exam_subject_id' => $subject, 'expected_exam_revision' => $this->examRevision(), 'configuration_revision' => (int) $class->configuration_revision, 'roster_revision' => (int) $class->roster_revision, 'batch_revision' => (int) (MarksBatch::where('exam_subject_id', $subject)->where('cohort_id', $cohort)->value('draft_revision') ?? 0)];
    }

    protected function openProcessing(): void
    {
        $this->post('/admin/examinations/'.$this->f['exam'].'/transition', ['expected_revision' => $this->examRevision(), 'target' => 'Processing', 'reason' => 'Verified complete all-section source', 'confirmed' => 1])->assertRedirect();
    }

    protected function resultPayload(array $changes = []): array
    {
        $class = DB::table('exam_classes')->where('id', $this->f['class'])->first();

        return array_replace(['exam_id' => $this->f['exam'], 'exam_class_id' => $this->f['class'], 'expected_exam_revision' => $this->examRevision(), 'source_revision' => (int) $class->source_revision, 'configuration_revision' => (int) $class->configuration_revision, 'roster_revision' => (int) $class->roster_revision, 'request_key' => '00000000-0000-4000-8000-000000000001', 'confirmed' => 1], $changes);
    }
}
