<?php

namespace Tests\Feature\Database;

use App\Models\MarksBatch;
use App\Models\MarksSubmission;
use App\Models\SubmittedMark;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MarksDatabaseTestCase;

class MarksSubmissionsTest extends MarksDatabaseTestCase
{
    private const SUBMISSIONS = '2026_12_22_001000_create_marks_submissions_and_snapshots.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFile(self::SUBMISSIONS);
    }

    public function test_complete_metadata_current_fk_and_reverse_rollback_reapplication(): void
    {
        $database = DB::connection()->getDatabaseName();
        $constraints = DB::table('information_schema.table_constraints')->where('CONSTRAINT_SCHEMA', $database);
        $this->assertSame(38, DB::table('information_schema.tables')->where('TABLE_SCHEMA', $database)->where('TABLE_TYPE', 'BASE TABLE')->count());
        $this->assertSame(93, (clone $constraints)->where('CONSTRAINT_TYPE', 'CHECK')->where('ENFORCED', 'YES')->count());
        $this->assertSame(57, (clone $constraints)->where('CONSTRAINT_NAME', 'like', 'uq_%')->count());
        $this->assertSame(58, (clone $constraints)->where('CONSTRAINT_TYPE', 'FOREIGN KEY')->count());
        $this->assertSame(14, DB::table('information_schema.triggers')->where('TRIGGER_SCHEMA', $database)->count());
        $this->assertSame(0, DB::table('information_schema.referential_constraints')->where('CONSTRAINT_SCHEMA', $database)->where(fn ($q) => $q->where('DELETE_RULE', '<>', 'RESTRICT')->orWhere('UPDATE_RULE', '<>', 'RESTRICT'))->count());
        $this->assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS timezone')->timezone);
        $this->assertSame(1, DB::selectOne('SELECT @@restrict_fk_on_non_standard_key AS enabled')->enabled);
        $fk = DB::select("SELECT COLUMN_NAME AS child, REFERENCED_COLUMN_NAME AS parent FROM information_schema.key_column_usage WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME='fk_marks_batches_3' ORDER BY ORDINAL_POSITION");
        $this->assertSame(['current_submission_id', 'id'], array_column($fk, 'child'));
        $this->assertSame(['id', 'batch_id'], array_column($fk, 'parent'));
        foreach (['marks_batches', 'marks_entries', 'marks_submissions', 'submitted_marks', 'grading_bands'] as $table) {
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
        $this->assertSame(1, (clone $constraints)->where('CONSTRAINT_NAME', 'ck_exam_classes_publication_pending')->count());
        $this->assertSame(0, (clone $constraints)->where('CONSTRAINT_NAME', 'fk_exam_classes_5')->count());
        $this->rollbackFile(self::SUBMISSIONS);
        $this->assertFalse(Schema::hasTable('marks_submissions'));
        $this->assertFalse(Schema::hasIndex('marks_batches', 'fk_marks_batches_3'));
        $this->assertSame(1, DB::table('information_schema.table_constraints')->where('CONSTRAINT_SCHEMA', $database)->where('CONSTRAINT_NAME', 'ck_marks_batches_submission_pending')->count());
        $this->rollbackFile(self::DRAFTS);
        $this->rollbackFile(self::BANDS);
        $this->assertTrue(Schema::hasTable('grading_policies'));
        $this->assertSame(6, DB::table('information_schema.triggers')->where('TRIGGER_SCHEMA', $database)->count());
        foreach ([self::BANDS, self::DRAFTS, self::SUBMISSIONS] as $file) {
            $this->migrateFile($file);
        }
        $this->assertTrue(Schema::hasTable('submitted_marks'));
    }

    public function test_submission_revision_uniqueness_review_fields_and_current_scope(): void
    {
        $f = $this->marksFixture();
        $row = $this->submissionRow($f['batch'], $f['actor']);
        $first = DB::table('marks_submissions')->insertGetId($row);
        $this->rejected(fn () => DB::table('marks_submissions')->insert(array_replace($row, ['draft_revision' => 2])), 1062, 'uq_marks_submissions_1');
        $this->rejected(fn () => DB::table('marks_submissions')->insert(array_replace($row, ['submission_no' => 2])), 1062, 'uq_marks_submissions_2');
        $candidate = $this->submissionRow($f['batch'], $f['actor'], 2);
        foreach ([
            [['status' => 'Unknown'], 'ck_marks_submissions_review'],
            [['submission_no' => 0], 'ck_marks_submissions_versions'],
            [['draft_revision' => 0], 'ck_marks_submissions_versions'],
            [['status' => 'Verified'], 'ck_marks_submissions_review'],
            [['status' => 'Returned', 'reviewed_by' => $f['actor'], 'reviewed_at' => '2026-07-16 02:00:00'], 'ck_marks_submissions_review'],
            [['reviewed_by' => $f['actor']], 'ck_marks_submissions_review_pair'],
            [['reviewed_by' => $f['actor'], 'reviewed_at' => '2026-07-16 02:00:00'], 'ck_marks_submissions_review'],
        ] as [$changes, $check]) {
            $this->rejected(fn () => DB::table('marks_submissions')->insert(array_replace($candidate, $changes)), 3819, $check);
        }
        foreach ([
            [['batch_id' => 99999], 'fk_marks_submissions_1'],
            [['submitted_by' => 99999], 'fk_marks_submissions_2'],
            [['status' => 'Verified', 'reviewed_by' => 99999, 'reviewed_at' => '2026-07-16 02:00:00'], 'fk_marks_submissions_3'],
        ] as [$changes, $fk]) {
            $this->rejected(fn () => DB::table('marks_submissions')->insert(array_replace($candidate, $changes)), 1452, $fk);
        }
        $other = $this->secondMarksScope($f);
        $foreign = DB::table('marks_submissions')->insertGetId($this->submissionRow($other['batch'], $f['actor']));
        DB::table('marks_batches')->where('id', $f['batch'])->update(['current_submission_id' => $first]);
        $this->rejected(fn () => DB::table('marks_batches')->where('id', $f['batch'])->update(['current_submission_id' => $foreign]), 1452, 'fk_marks_batches_3');
        $this->assertSame($first, MarksBatch::findOrFail($f['batch'])->currentSubmission->id);
    }

    public function test_snapshot_constraints_scope_alignment_and_nullable_decimal_values(): void
    {
        $f = $this->marksFixture();
        $entry = DB::table('marks_entries')->insertGetId($f['entryRow'] + ['theory_mark' => '0.00', 'practical_mark' => '5.25']);
        $submission = DB::table('marks_submissions')->insertGetId($this->submissionRow($f['batch'], $f['actor']));
        $row = $this->snapshotRow($submission, $entry);
        $other = $this->secondMarksScope($f);
        $foreign = DB::table('marks_submissions')->insertGetId($this->submissionRow($other['batch'], $f['actor']));
        foreach ([
            [['submission_id' => $foreign], 'fk_submitted_marks_1'],
            [['marks_entry_id' => $other['entry']], 'fk_submitted_marks_2'],
            [['participant_subject_id' => $other['participantSubject']], 'fk_submitted_marks_2'],
            [['author_id' => 99999], 'fk_submitted_marks_3'],
            [['last_editor_id' => 99999], 'fk_submitted_marks_4'],
        ] as [$changes, $fk]) {
            $this->rejected(fn () => DB::table('submitted_marks')->insert(array_replace($row, $changes)), 1452, $fk);
        }
        foreach ([
            [['theory_mark' => -0.01], 'ck_submitted_marks_theory_nonnegative'],
            [['practical_mark' => -0.01], 'ck_submitted_marks_practical_nonnegative'],
            [['theory_absent' => 1], 'ck_submitted_marks_theory_absence'],
            [['practical_absent' => 1], 'ck_submitted_marks_practical_absence'],
            [['theory_absent' => 2, 'theory_mark' => null], 'ck_submitted_marks_theory_absent'],
            [['practical_absent' => 2, 'practical_mark' => null], 'ck_submitted_marks_practical_absent'],
        ] as [$changes, $check]) {
            $this->rejected(fn () => DB::table('submitted_marks')->insert(array_replace($row, $changes)), 3819, $check);
        }
        $id = DB::table('submitted_marks')->insertGetId($row);
        $this->rejected(fn () => DB::table('submitted_marks')->insert($row), 1062, 'uq_submitted_marks_1');
        $model = SubmittedMark::findOrFail($id);
        $this->assertSame('0.00', $model->theory_mark);
        $this->assertSame('5.25', $model->practical_mark);
        $this->assertFalse($model->theory_absent);
        $this->assertSame($entry, $model->marksEntry->id);
        $this->assertSame($submission, $model->submission->id);
        $this->assertSame($f['batch'], $model->batch->id);
        $this->assertSame($f['participantSubject'], $model->participantSubject->id);
        $this->assertSame($f['actor'], $model->author->id);
        $this->assertSame($f['actor'], $model->lastEditor->id);
        $second = DB::table('marks_submissions')->insertGetId($this->submissionRow($f['batch'], $f['actor'], 2));
        $missing = DB::table('submitted_marks')->insertGetId(array_replace($row, ['submission_id' => $second, 'theory_mark' => null]));
        $this->assertNull(SubmittedMark::findOrFail($missing)->theory_mark);
        $this->assertFalse(SubmittedMark::findOrFail($missing)->theory_absent);
        $third = DB::table('marks_submissions')->insertGetId($this->submissionRow($f['batch'], $f['actor'], 3));
        $absent = DB::table('submitted_marks')->insertGetId(array_replace($row, ['submission_id' => $third, 'theory_mark' => null, 'theory_absent' => 1]));
        $this->assertNull(SubmittedMark::findOrFail($absent)->theory_mark);
        $this->assertTrue(SubmittedMark::findOrFail($absent)->theory_absent);
        $meta = DB::selectOne("SELECT NUMERIC_PRECISION AS precision_value, NUMERIC_SCALE AS scale_value FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='submitted_marks' AND COLUMN_NAME='theory_mark'");
        $this->assertSame(8, $meta->precision_value);
        $this->assertSame(2, $meta->scale_value);
    }

    public function test_review_once_immutable_snapshots_and_historical_authorship(): void
    {
        $f = $this->marksFixture();
        $entry = DB::table('marks_entries')->insertGetId($f['entryRow'] + ['theory_mark' => '10.00', 'practical_mark' => '5.00']);
        $first = DB::table('marks_submissions')->insertGetId($this->submissionRow($f['batch'], $f['actor']));
        $snapshot = DB::table('submitted_marks')->insertGetId($this->snapshotRow($first, $entry));
        DB::table('marks_batches')->where('id', $f['batch'])->update(['current_submission_id' => $first]);
        DB::table('marks_submissions')->where('id', $first)->update(['status' => 'Returned', 'reviewed_by' => $f['actor'], 'reviewed_at' => '2026-07-16 02:00:00.123456', 'review_reason' => 'Synthetic correction required']);
        $this->rejected(fn () => DB::table('marks_submissions')->where('id', $first)->update(['draft_revision' => 2]), 1644, 'Submission identity and source revision are immutable');
        $this->rejected(fn () => DB::table('marks_submissions')->where('id', $first)->update(['status' => 'Verified']), 1644, 'Submission review may transition only once');
        $this->rejected(fn () => DB::table('marks_submissions')->where('id', $first)->update(['review_reason' => 'synthetic correction required']), 1644, 'Submission review may transition only once');
        $this->rejected(fn () => DB::table('marks_submissions')->where('id', $first)->delete(), 1644, 'Submission history cannot be deleted');
        $this->rejected(fn () => DB::table('submitted_marks')->where('id', $snapshot)->update(['theory_mark' => '11.00']), 1644, 'Submitted marks snapshots are immutable');
        $this->rejected(fn () => DB::table('submitted_marks')->where('id', $snapshot)->delete(), 1644, 'Submitted marks snapshots are immutable');
        $editor = DB::table('users')->insertGetId(['name' => 'Synthetic Editor', 'username' => 'review.admin', 'password' => 'synthetic-fixture', 'role' => 'Admin']);
        DB::table('marks_entries')->where('id', $entry)->update(['theory_mark' => '12.50', 'last_modified_by' => $editor, 'revision' => 2]);
        $second = DB::table('marks_submissions')->insertGetId($this->submissionRow($f['batch'], $editor, 2));
        $latest = DB::table('submitted_marks')->insertGetId($this->snapshotRow($second, $entry));
        DB::table('marks_batches')->where('id', $f['batch'])->update(['current_submission_id' => $second, 'draft_revision' => 2, 'last_submission_no' => 2]);
        DB::table('marks_submissions')->where('id', $second)->update(['status' => 'Verified', 'reviewed_by' => $f['actor'], 'reviewed_at' => '2026-07-16 03:00:00.123456']);
        $this->assertSame('10.00', SubmittedMark::findOrFail($snapshot)->theory_mark);
        $this->assertSame('12.50', SubmittedMark::findOrFail($latest)->theory_mark);
        $this->assertSame($f['actor'], SubmittedMark::findOrFail($latest)->author_id);
        $this->assertSame($editor, SubmittedMark::findOrFail($latest)->last_editor_id);
        $this->assertSame('Returned', MarksSubmission::findOrFail($first)->status);
        $current = MarksBatch::findOrFail($f['batch'])->currentSubmission;
        $this->assertSame($second, $current->id);
        $this->assertSame('Verified', $current->status);
        $this->assertSame($editor, $current->submittedBy->id);
        $this->assertSame($f['actor'], $current->reviewedBy->id);
        $this->assertSame('123456', $current->reviewed_at->format('u'));
        $this->assertSame($latest, $current->marks->sole()->id);
        $this->assertSame(2, $current->batch->submissions->count());
        $this->assertSame(2, SubmittedMark::findOrFail($snapshot)->marksEntry->submittedMarks->count());
        $migration = require database_path('migrations/'.self::SUBMISSIONS);
        try {
            $migration->down();
            $this->fail('Historical submission rollback must fail.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Rollback refused', $error->getMessage());
        }
        $this->assertSame($second, MarksBatch::findOrFail($f['batch'])->current_submission_id);
        $this->assertSame(2, SubmittedMark::count());
    }
}
