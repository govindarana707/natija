<?php

namespace Tests\Feature\Database;

use App\Models\MarksBatch;
use App\Models\MarksEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MarksDatabaseTestCase;

class MarksDraftTest extends MarksDatabaseTestCase
{
    public function test_empty_rollback_reapplication_and_populated_guard(): void
    {
        $this->rollbackFile(self::DRAFTS);
        $this->assertFalse(Schema::hasTable('marks_batches'));
        $this->assertTrue(Schema::hasTable('grading_policies'));
        $this->migrateFile(self::DRAFTS);
        $f = $this->marksFixture();
        $migration = require database_path('migrations/'.self::DRAFTS);
        try {
            $migration->down();
            $this->fail('Populated draft rollback must fail.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Rollback refused', $error->getMessage());
        }
        $this->assertTrue(Schema::hasTable('marks_entries'));
        $this->assertSame($f['batch'], MarksBatch::sole()->id);
    }

    public function test_scope_keys_composite_foreign_keys_and_batch_guards(): void
    {
        $f = $this->marksFixture();
        $this->rejected(fn () => DB::table('marks_batches')->insert($f['batchRow']), 1062, 'uq_marks_batches_1');
        $this->rejected(fn () => DB::table('marks_batches')->where('id', $f['batch'])->update(['current_submission_id' => 1]), 3819, 'ck_marks_batches_submission_pending');
        $this->rejected(fn () => DB::table('marks_batches')->where('id', $f['batch'])->update(['status' => 'Unknown']), 3819, 'ck_marks_batches_status');
        $this->rejected(fn () => DB::table('marks_batches')->where('id', $f['batch'])->update(['draft_revision' => 0]), 3819, 'ck_marks_batches_revision');
        [$otherOffering, $otherCohort] = $this->scope($f['session'], 'Class 10');
        $this->rejected(fn () => DB::table('marks_batches')->where('id', $f['batch'])->update(['cohort_id' => $otherCohort]), 1452, 'fk_marks_batches_2');
        $otherClass = DB::table('exam_classes')->insertGetId($this->examClassRow($f['exam'], $f['session'], $otherOffering));
        $this->rejected(fn () => DB::table('marks_batches')->where('id', $f['batch'])->update(['exam_class_id' => $otherClass]), 1452, 'fk_marks_batches_1');
        $curriculum = $this->subjectOffering($f['offering'], 'SECOND-9', 'Compulsory');
        $subject = DB::table('exam_subjects')->insertGetId($this->examSubjectRow($f['class'], $f['offering'], $curriculum));
        $otherBatch = DB::table('marks_batches')->insertGetId(array_replace($f['batchRow'], ['exam_subject_id' => $subject]));
        $otherParticipantSubject = DB::table('participant_subjects')->insertGetId(['participant_id' => $f['participant'], 'exam_class_id' => $f['class'], 'class_offering_id' => $f['offering'], 'cohort_id' => $f['cohort'], 'exam_subject_id' => $subject]);
        foreach ([
            [['batch_id' => $otherBatch], 'fk_marks_entries_1'],
            [['participant_subject_id' => $otherParticipantSubject], 'fk_marks_entries_2'],
            [['created_by' => 99999], 'fk_marks_entries_3'],
            [['created_assignment_id' => 99999], 'fk_marks_entries_4'],
            [['last_modified_by' => 99999], 'fk_marks_entries_5'],
        ] as [$changes, $fk]) {
            $this->rejected(fn () => DB::table('marks_entries')->insert(array_replace($f['entryRow'], $changes)), 1452, $fk);
        }
        $id = DB::table('marks_entries')->insertGetId($f['entryRow']);
        $this->rejected(fn () => DB::table('marks_entries')->insert($f['entryRow']), 1062, 'uq_marks_entries_1');
        $model = MarksEntry::findOrFail($id);
        $this->assertSame($f['batch'], $model->batch->id);
        $this->assertSame($id, $model->batch->entries->sole()->id);
        $this->assertSame($id, $model->participantSubject->marksEntry->id);
        $this->assertSame($f['cohort'], $model->cohort->id);
        $this->assertSame($f['examSubject'], $model->examSubject->id);
        $this->assertSame($f['class'], $model->batch->examClass->id);
        $this->assertSame($f['offering'], $model->batch->classOffering->id);
    }

    public function test_fixed_precision_missing_zero_absence_and_original_authorship(): void
    {
        $f = $this->marksFixture();
        $teacherUser = DB::table('users')->insertGetId(['name' => 'Synthetic Teacher', 'username' => 'teacher.one', 'role' => 'Teacher', 'password' => 'synthetic-fixture']);
        $teacher = DB::table('teachers')->insertGetId(['user_id' => $teacherUser, 'teacher_code' => 'TCH0001', 'full_name' => 'Synthetic Teacher', 'gender' => 'Test label', 'dob' => '1990-01-01', 'phone' => '0000000000', 'address' => 'Test Address', 'qualification' => 'Test Qualification', 'designation' => 'Teacher', 'joining_date' => '2020-01-01']);
        $assignment = DB::table('teacher_assignments')->insertGetId(['teacher_id' => $teacher, 'class_offering_id' => $f['offering'], 'cohort_id' => $f['cohort'], 'subject_offering_id' => DB::table('exam_subjects')->where('id', $f['examSubject'])->value('subject_offering_id'), 'starts_at' => '2026-04-15 00:00:00', 'reason' => 'Synthetic assignment', 'assigned_by' => $f['actor']]);
        $id = DB::table('marks_entries')->insertGetId(array_replace($f['entryRow'], ['created_by' => $teacherUser, 'created_assignment_id' => $assignment, 'last_modified_by' => $teacherUser]));
        $model = MarksEntry::findOrFail($id);
        $this->assertNull($model->theory_mark);
        $this->assertFalse($model->theory_absent);
        DB::table('marks_entries')->where('id', $id)->update(['theory_mark' => '0.00', 'practical_mark' => '12.34']);
        $this->assertSame('0.00', $model->fresh()->theory_mark);
        $this->assertSame('12.34', $model->fresh()->practical_mark);
        DB::table('marks_entries')->where('id', $id)->update(['theory_mark' => null, 'theory_absent' => 1]);
        $this->assertNull($model->fresh()->theory_mark);
        $this->assertTrue($model->fresh()->theory_absent);
        foreach ([
            [['theory_mark' => -0.01, 'theory_absent' => 0], 'ck_marks_entries_theory_nonnegative'],
            [['practical_mark' => -0.01], 'ck_marks_entries_practical_nonnegative'],
            [['theory_mark' => 0], 'ck_marks_entries_theory_absence'],
            [['practical_absent' => 1], 'ck_marks_entries_practical_absence'],
            [['theory_absent' => 2], 'ck_marks_entries_theory_absent'],
            [['practical_absent' => 2, 'practical_mark' => null], 'ck_marks_entries_practical_absent'],
            [['revision' => 0], 'ck_marks_entries_revision'],
        ] as [$changes, $check]) {
            $this->rejected(fn () => DB::table('marks_entries')->where('id', $id)->update($changes), 3819, $check);
        }
        $this->rejected(fn () => DB::table('marks_entries')->where('id', $id)->update(['practical_mark' => '1000000.00']), 1264, 'practical_mark');
        // Storage converts excess scale: future server input validation must reject it first.
        DB::table('marks_entries')->where('id', $id)->update(['practical_mark' => '1.235']);
        $this->assertSame('1.24', $model->fresh()->practical_mark);
        DB::table('marks_entries')->where('id', $id)->update(['practical_mark' => '12.50', 'last_modified_by' => $f['actor']]);
        $this->assertSame($teacherUser, $model->fresh()->createdBy->id);
        $this->assertSame($f['actor'], $model->fresh()->lastModifiedBy->id);
        $this->assertSame($assignment, $model->createdAssignment->id);
        $this->assertSame($id, $model->createdAssignment->createdMarksEntries->sole()->id);
        foreach (['created_by' => $f['actor'], 'created_assignment_id' => null, 'batch_id' => 99999] as $column => $value) {
            $this->rejected(fn () => DB::table('marks_entries')->where('id', $id)->update([$column => $value]), 1644, 'Marks entry identity and original authorship are immutable');
        }
        $meta = DB::selectOne("SELECT NUMERIC_PRECISION AS precision_value, NUMERIC_SCALE AS scale_value FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='marks_entries' AND COLUMN_NAME='theory_mark'");
        $this->assertSame(8, $meta->precision_value);
        $this->assertSame(2, $meta->scale_value);
    }
}
