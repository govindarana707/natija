<?php

namespace Tests\Feature\Database;

use App\Models\ResultRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ResultDatabaseTestCase;

class ResultRunsTest extends ResultDatabaseTestCase
{
    public function test_migration_rollback_keys_scopes_and_run_constraints(): void
    {
        $this->rollbackFile(self::RUNS);
        $this->assertFalse(Schema::hasTable('result_runs'));
        $this->migrateFile(self::RUNS);
        $f = $this->marksFixture();
        $row = $this->runRow($f['class'], $f['actor']);
        foreach ([
            [['run_no' => 0], 'ck_result_runs_versions'],
            [['source_revision' => 0], 'ck_result_runs_versions'],
            [['configuration_revision' => 0], 'ck_result_runs_versions'],
            [['roster_revision' => 0], 'ck_result_runs_versions'],
            [['status' => 'Unknown'], 'ck_result_runs_status'],
            [['rank_ready' => 2], 'ck_result_runs_rank_ready'],
            [['verified_by' => $f['actor']], 'ck_result_runs_verification_actor'],
            [['verified_at' => '2026-07-17 01:00:00', 'verified_by' => $f['actor'], 'verified_source_revision' => 1], 'ck_result_runs_verification'],
            [['status' => 'Complete', 'verified_at' => '2026-07-17 01:00:00', 'verified_by' => $f['actor'], 'verified_source_revision' => 2], 'ck_result_runs_verified_source'],
        ] as [$changes, $check]) {
            $this->rejected(fn () => DB::table('result_runs')->insert(array_replace($row, $changes)), 3819, $check);
        }
        foreach ([['exam_class_id' => 'fk_result_runs_1'], ['grading_policy_id' => 'fk_result_runs_2'], ['processed_by' => 'fk_result_runs_3']] as $fields) {
            $field = array_key_first($fields);
            $this->rejected(fn () => DB::table('result_runs')->insert(array_replace($row, [$field => 99999])), 1452, $fields[$field]);
        }
        $this->rejected(fn () => DB::table('result_runs')->insert(array_replace($row, ['status' => 'Complete', 'verified_by' => 99999, 'verified_at' => '2026-07-17 01:00:00', 'verified_source_revision' => 1])), 1452, 'fk_result_runs_4');
        $id = DB::table('result_runs')->insertGetId($row);
        $this->rejected(fn () => DB::table('result_runs')->insert(array_replace($this->runRow($f['class'], $f['actor'], 2), ['run_no' => 1])), 1062, 'uq_result_runs_1');
        $this->rejected(fn () => DB::table('result_runs')->insert(array_replace($this->runRow($f['class'], $f['actor'], 2), ['source_revision' => 1])), 1062, 'uq_result_runs_2');
        $this->rejected(fn () => DB::table('result_runs')->insert(array_replace($this->runRow($f['class'], $f['actor'], 2), ['request_key' => $row['request_key']])), 1062, 'uq_result_runs_3');
        $model = ResultRun::findOrFail($id);
        $this->assertSame($f['class'], $model->examClass->id);
        $this->assertSame($id, $model->examClass->resultRuns->sole()->id);
        $this->assertSame(['synthetic_fixture' => true], $model->input_manifest);
        $this->assertSame($f['actor'], $model->processedBy->id);
        $this->assertFalse($model->rank_ready);
        $migration = require database_path('migrations/'.self::RUNS);
        try {
            $migration->down();
            $this->fail('Populated run rollback must fail.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Rollback refused', $error->getMessage());
        }
    }

    public function test_failed_retry_identity_complete_sealing_and_once_only_verification(): void
    {
        $f = $this->marksFixture();
        $id = DB::table('result_runs')->insertGetId($this->runRow($f['class'], $f['actor']));
        DB::table('result_runs')->where('id', $id)->update(['status' => 'Failed', 'failure_code' => 'SYNTHETIC']);
        DB::table('result_runs')->where('id', $id)->update(['status' => 'Running', 'failure_code' => null]);
        $this->rejected(fn () => DB::table('result_runs')->where('id', $id)->update(['source_revision' => 2]), 1644, 'Result run revision identity is immutable');
        DB::table('result_runs')->where('id', $id)->update(['status' => 'Complete', 'processed_at' => '2026-07-17 01:00:00.123456', 'rank_ready' => 1]);
        $this->rejected(fn () => DB::table('result_runs')->where('id', $id)->update(['school_snapshot' => '{"changed":true}']), 1644, 'Complete result run content is immutable');
        $this->rejected(fn () => DB::table('result_runs')->where('id', $id)->delete(), 1644, 'Sealed result runs cannot be deleted');
        DB::table('result_runs')->where('id', $id)->update(['verified_by' => $f['actor'], 'verified_at' => '2026-07-17 02:00:00.123456', 'verified_source_revision' => 1]);
        $this->rejected(fn () => DB::table('result_runs')->where('id', $id)->update(['verified_at' => null, 'verified_by' => null, 'verified_source_revision' => null]), 1644, 'Result verification can only be recorded once');
        $model = ResultRun::findOrFail($id);
        $this->assertSame(1, ResultRun::count());
        $this->assertSame($f['actor'], $model->verifiedBy->id);
        $this->assertSame('123456', $model->verified_at->format('u'));
        $this->assertSame(1, $model->verified_source_revision);
    }
}
