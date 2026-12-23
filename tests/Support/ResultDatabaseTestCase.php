<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

abstract class ResultDatabaseTestCase extends MarksDatabaseTestCase
{
    protected const RUNS = '2026_12_22_001100_create_result_runs.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFile('2026_12_22_001000_create_marks_submissions_and_snapshots.php');
        $this->migrateFile(self::RUNS);
    }

    protected function runRow(int $class, int $actor, int $number = 1): array
    {
        return ['exam_class_id' => $class, 'run_no' => $number, 'source_revision' => $number, 'configuration_revision' => 1, 'roster_revision' => 1, 'grading_policy_id' => DB::table('exam_classes')->where('id', $class)->value('grading_policy_id'), 'calculation_version' => 'synthetic-v1', 'request_key' => '00000000-0000-4000-8000-'.str_pad((string) $number, 12, '0', STR_PAD_LEFT), 'school_snapshot' => '{"synthetic_fixture":true}', 'policy_snapshot' => '{"synthetic_fixture":true}', 'input_manifest' => '{"synthetic_fixture":true}', 'processed_by' => $actor];
    }

    protected function resultFixture(): array
    {
        $f = $this->marksFixture();
        $entry = DB::table('marks_entries')->insertGetId($f['entryRow'] + ['theory_mark' => '10.00', 'practical_mark' => '5.00']);
        $submission = DB::table('marks_submissions')->insertGetId($this->submissionRow($f['batch'], $f['actor']));
        $mark = DB::table('submitted_marks')->insertGetId($this->snapshotRow($submission, $entry));
        DB::table('marks_submissions')->where('id', $submission)->update(['status' => 'Verified', 'reviewed_by' => $f['actor'], 'reviewed_at' => '2026-07-17 00:00:00']);
        DB::table('marks_batches')->where('id', $f['batch'])->update(['current_submission_id' => $submission, 'status' => 'Verified', 'last_submission_no' => 1]);
        $run = DB::table('result_runs')->insertGetId($this->runRow($f['class'], $f['actor']));
        $studentRow = ['result_run_id' => $run, 'exam_class_id' => $f['class'], 'participant_id' => $f['participant'], 'identity_snapshot' => $f['row']['identity_snapshot']];
        $studentResult = DB::table('student_results')->insertGetId($studentRow);
        $subjectRow = ['student_result_id' => $studentResult, 'participant_id' => $f['participant'], 'participant_subject_id' => $f['participantSubject'], 'submitted_mark_id' => $mark, 'configuration_snapshot' => '{"synthetic_fixture":true}', 'subject_max' => '100.00'];

        return $f + compact('entry', 'submission', 'mark', 'run', 'studentRow', 'studentResult', 'subjectRow');
    }

    protected function passValues(): array
    {
        return ['applicable_max_total' => '100.00', 'obtained_total' => '15.00', 'percentage_display' => '15.00', 'weighted_grade_sum' => '1.0000', 'credit_sum' => '1.00', 'gpa_display' => '1.00', 'result_status' => 'Pass', 'comparability_signature' => str_repeat('c', 32), 'comparability_snapshot' => '{"synthetic_fixture":true}', 'rank_number' => 1];
    }
}
