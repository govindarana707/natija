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
}
