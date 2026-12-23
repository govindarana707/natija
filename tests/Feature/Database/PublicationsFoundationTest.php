<?php

namespace Tests\Feature\Database;

use App\Models\ExamClass;
use App\Models\Publication;
use App\Models\ResultRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ResultDatabaseTestCase;

class PublicationsFoundationTest extends ResultDatabaseTestCase
{
    private const RESULTS = '2026_12_22_001200_create_student_and_subject_results.php';

    private const PUBLICATIONS = '2026_12_22_001300_create_publications_and_current_pointer.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFile(self::RESULTS);
        $this->migrateFile(self::PUBLICATIONS);
    }

    public function test_full_schema_metadata_and_reverse_rollback_restore_pending_guard(): void
    {
        $database = DB::connection()->getDatabaseName();
        $constraints = DB::table('information_schema.table_constraints')->where('CONSTRAINT_SCHEMA', $database);
        $this->assertSame(42, DB::table('information_schema.tables')->where('TABLE_SCHEMA', $database)->where('TABLE_TYPE', 'BASE TABLE')->count());
        $this->assertSame(113, (clone $constraints)->where('CONSTRAINT_TYPE', 'CHECK')->where('ENFORCED', 'YES')->count());
        $this->assertSame(67, (clone $constraints)->where('CONSTRAINT_NAME', 'like', 'uq_%')->count());
        $this->assertSame(72, (clone $constraints)->where('CONSTRAINT_TYPE', 'FOREIGN KEY')->count());
        $this->assertSame(25, DB::table('information_schema.triggers')->where('TRIGGER_SCHEMA', $database)->count());
        $this->assertSame(0, DB::table('information_schema.referential_constraints')->where('CONSTRAINT_SCHEMA', $database)->where(fn ($q) => $q->where('DELETE_RULE', '<>', 'RESTRICT')->orWhere('UPDATE_RULE', '<>', 'RESTRICT'))->count());
        $this->assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS timezone')->timezone);
        $this->assertSame(1, DB::selectOne('SELECT @@restrict_fk_on_non_standard_key AS enabled')->enabled);
        $fk = DB::select("SELECT COLUMN_NAME AS child, REFERENCED_COLUMN_NAME AS parent FROM information_schema.key_column_usage WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME='fk_exam_classes_5' ORDER BY ORDINAL_POSITION");
        $this->assertSame(['current_publication_id', 'id'], array_column($fk, 'child'));
        $this->assertSame(['id', 'exam_class_id'], array_column($fk, 'parent'));
        foreach (['result_runs', 'student_results', 'subject_results', 'publications'] as $table) {
            $meta = DB::selectOne('SELECT ENGINE AS engine, TABLE_COLLATION AS collation FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
            $this->assertSame('InnoDB', $meta->engine);
            $this->assertSame('utf8mb4_0900_ai_ci', $meta->collation);
            foreach (['created_at', 'updated_at'] as $column) {
                $time = DB::selectOne('SELECT DATA_TYPE AS type, DATETIME_PRECISION AS precision_value, IS_NULLABLE AS nullable FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$table, $column]);
                $this->assertSame('datetime', $time->type);
                $this->assertSame(6, $time->precision_value);
                $this->assertSame('NO', $time->nullable);
            }
        }
        $signature = DB::selectOne("SELECT COLUMN_TYPE AS type FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_results' AND COLUMN_NAME='comparability_signature'");
        $this->assertSame('binary(32)', $signature->type);
        foreach (['obtained_total' => [14, 2], 'percentage_display' => [5, 2], 'weighted_grade_sum' => [20, 4], 'gpa_display' => [6, 2]] as $column => [$precision, $scale]) {
            $type = DB::selectOne("SELECT NUMERIC_PRECISION AS precision_value, NUMERIC_SCALE AS scale_value FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_results' AND COLUMN_NAME=?", [$column]);
            $this->assertSame($precision, $type->precision_value);
            $this->assertSame($scale, $type->scale_value);
        }
        $index = DB::select("SELECT NON_UNIQUE AS non_unique FROM information_schema.statistics WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_results' AND INDEX_NAME='student_results_merit_index'");
        $this->assertSame([1, 1, 1], array_column($index, 'non_unique'));
        $this->rollbackFile(self::PUBLICATIONS);
        $this->assertFalse(Schema::hasTable('publications'));
        $this->assertTrue(Schema::hasIndex('exam_classes', 'exam_classes_current_publication_id_index'));
        $this->assertSame(1, DB::table('information_schema.table_constraints')->where('CONSTRAINT_SCHEMA', $database)->where('CONSTRAINT_NAME', 'ck_exam_classes_publication_pending')->count());
        $this->rollbackFile(self::RESULTS);
        $this->rollbackFile(self::RUNS);
        $this->assertSame(14, DB::table('information_schema.triggers')->where('TRIGGER_SCHEMA', $database)->count());
        foreach ([self::RUNS, self::RESULTS, self::PUBLICATIONS] as $file) {
            $this->migrateFile($file);
        }
        $this->assertTrue(Schema::hasTable('publications'));
        $this->assertSame(0, DB::table('information_schema.table_constraints')->where('CONSTRAINT_SCHEMA', $database)->where('CONSTRAINT_NAME', 'ck_exam_classes_publication_pending')->count());
    }

    public function test_publication_history_scoped_pointer_replacement_and_withdrawal_primitives(): void
    {
        $f = $this->resultFixture();
        $row = $this->publicationRow($f['class'], $f['run'], $f['actor']);
        $this->rejected(fn () => DB::table('publications')->insert($row), 1644, 'Publication requires stored Complete verified rank-ready run flags');
        $this->seal($f['run'], $f['actor'], 1);
        $this->rejected(fn () => DB::table('publications')->insert(array_replace($row, ['reason' => ' '])), 3819, 'ck_publications_reason');
        $this->rejected(fn () => DB::table('publications')->insert(array_replace($row, ['published_by' => 99999])), 1452, 'fk_publications_3');
        $first = DB::table('publications')->insertGetId($row);
        DB::table('exam_classes')->where('id', $f['class'])->update(['current_publication_id' => $first]);
        $this->rejected(fn () => DB::table('publications')->insert($row), 1062, 'uq_publications_1');
        [$offering] = $this->scope($f['session'], 'Class 10');
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($f['exam'], $f['session'], $offering));
        $run = DB::table('result_runs')->insertGetId($this->runRow($class, $f['actor'], 10));
        $this->seal($run, $f['actor'], 10);
        $foreignRow = $this->publicationRow($class, $run, $f['actor']);
        $this->rejected(fn () => DB::table('publications')->insert(array_replace($foreignRow, ['exam_class_id' => $f['class']])), 1452, 'fk_publications_1');
        $this->rejected(fn () => DB::table('publications')->insert($foreignRow + ['supersedes_publication_id' => $first]), 1452, 'fk_publications_2');
        $foreign = DB::table('publications')->insertGetId($foreignRow);
        $this->rejected(fn () => DB::table('exam_classes')->where('id', $f['class'])->update(['current_publication_id' => $foreign]), 1452, 'fk_exam_classes_5');
        DB::table('exam_classes')->where('id', $f['class'])->update(['source_revision' => 2]);
        $this->assertSame($first, ExamClass::findOrFail($f['class'])->current_publication_id);
        $nextRun = DB::table('result_runs')->insertGetId($this->runRow($f['class'], $f['actor'], 2));
        $this->seal($nextRun, $f['actor'], 2);
        $nextRow = $this->publicationRow($f['class'], $nextRun, $f['actor']) + ['supersedes_publication_id' => $first];
        DB::beginTransaction();
        $failedReplacement = DB::table('publications')->insertGetId($nextRow);
        DB::table('exam_classes')->where('id', $f['class'])->update(['current_publication_id' => $failedReplacement]);
        DB::rollBack();
        $this->assertSame($first, ExamClass::findOrFail($f['class'])->current_publication_id);
        $second = DB::transaction(function () use ($nextRow, $f) {
            $id = DB::table('publications')->insertGetId($nextRow);
            DB::table('exam_classes')->where('id', $f['class'])->update(['current_publication_id' => $id, 'grant_epoch' => 2]);

            return $id;
        });
        $model = Publication::findOrFail($second);
        $this->assertSame($first, $model->supersedesPublication->id);
        $this->assertSame($second, $model->supersedesPublication->replacements->sole()->id);
        $this->assertSame($f['actor'], $model->publishedBy->id);
        $this->assertSame($nextRun, $model->resultRun->id);
        $this->assertSame($second, $model->resultRun->publication->id);
        $this->assertSame($second, $model->examClass->currentPublication->id);
        $this->assertSame(2, $model->examClass->publications->count());
        $this->assertSame('123456', $model->published_at->format('u'));
        $this->rejected(fn () => DB::table('publications')->where('id', $first)->update(['reason' => 'Edited']), 1644, 'Publication history is immutable');
        $this->rejected(fn () => DB::table('publications')->where('id', $first)->delete(), 1644, 'Publication history is immutable');
        $this->rejected(fn () => DB::table('result_runs')->where('id', $f['run'])->update(['policy_snapshot' => '{"changed":true}']), 1644, 'Complete result run content is immutable');
        DB::table('exam_classes')->where('id', $f['class'])->update(['current_publication_id' => null, 'grant_epoch' => 3]);
        $this->assertNull(ExamClass::findOrFail($f['class'])->currentPublication);
        $this->assertTrue(Publication::whereKey($first)->exists());
        $this->assertTrue(Publication::whereKey($second)->exists());
        $this->assertSame('Complete', ResultRun::findOrFail($f['run'])->status);
        $migration = require database_path('migrations/'.self::PUBLICATIONS);
        try {
            $migration->down();
            $this->fail('Published history must block rollback.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Rollback refused', $error->getMessage());
        }
    }

    private function seal(int $run, int $actor, int $source): void
    {
        DB::table('result_runs')->where('id', $run)->update(['status' => 'Complete', 'processed_at' => '2026-07-17 01:00:00.123456', 'rank_ready' => 1]);
        DB::table('result_runs')->where('id', $run)->update(['verified_by' => $actor, 'verified_at' => '2026-07-17 02:00:00.123456', 'verified_source_revision' => $source]);
    }

    private function publicationRow(int $class, int $run, int $actor): array
    {
        return ['exam_class_id' => $class, 'result_run_id' => $run, 'published_by' => $actor, 'published_at' => '2026-07-17 03:00:00.123456', 'reason' => 'Synthetic publication revision', 'template_version' => 'synthetic-v1'];
    }
}
