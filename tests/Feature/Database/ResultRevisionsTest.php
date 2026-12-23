<?php

namespace Tests\Feature\Database;

use App\Models\StudentResult;
use App\Models\SubjectResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ResultDatabaseTestCase;

class ResultRevisionsTest extends ResultDatabaseTestCase
{
    protected const RESULTS = '2026_12_22_001200_create_student_and_subject_results.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFile(self::RESULTS);
    }

    public function test_empty_rollback_reapplication_student_constraints_and_shared_ranks(): void
    {
        $this->rollbackFile(self::RESULTS);
        $this->assertFalse(Schema::hasTable('student_results'));
        $this->migrateFile(self::RESULTS);
        $f = $this->resultFixture();
        $this->rejected(fn () => DB::table('student_results')->insert($f['studentRow']), 1062, 'uq_student_results_1');
        foreach ([
            [['result_status' => 'Unknown'], 'ck_student_results_result_status'],
            [['applicable_max_total' => 0], 'ck_student_results_totals'],
            [['obtained_total' => -0.01], 'ck_student_results_totals'],
            [['obtained_total' => 101, 'applicable_max_total' => 100], 'ck_student_results_totals'],
            [['percentage_display' => 100.01], 'ck_student_results_percentage'],
            [['weighted_grade_sum' => -0.0001], 'ck_student_results_gpa'],
            [['credit_sum' => 0], 'ck_student_results_gpa'],
            [['gpa_display' => 1], 'ck_student_results_unfinished_gpa'],
            [['rank_number' => 1], 'ck_student_results_rank'],
            [['result_status' => 'NG'], 'ck_student_results_complete'],
        ] as [$changes, $check]) {
            $this->rejected(fn () => DB::table('student_results')->where('id', $f['studentResult'])->update($changes), 3819, $check);
        }
        $ng = ['result_status' => 'NG', 'applicable_max_total' => 100, 'obtained_total' => 15, 'percentage_display' => 15];
        DB::table('student_results')->where('id', $f['studentResult'])->update($ng);
        $this->rejected(fn () => DB::table('student_results')->where('id', $f['studentResult'])->update(['gpa_display' => 1]), 3819, 'ck_student_results_ng_gpa');
        $this->assertNull(StudentResult::findOrFail($f['studentResult'])->gpa_display);
        DB::table('student_results')->where('id', $f['studentResult'])->update($this->passValues());
        $this->rejected(fn () => DB::table('student_results')->where('id', $f['studentResult'])->update(['rank_number' => 0]), 3819, 'ck_student_results_rank');
        $this->rejected(fn () => DB::table('student_results')->where('id', $f['studentResult'])->update(['comparability_signature' => null]), 3819, 'ck_student_results_rank');
        $this->rejected(fn () => DB::table('student_results')->where('id', $f['studentResult'])->update(['gpa_display' => null]), 3819, 'ck_student_results_pass_gpa');
        $student = $this->student('ST000002');
        $enrollment = DB::table('enrollments')->insertGetId($this->enrollmentRow($f['session'], $f['offering'], $f['cohort'], $student, $f['actor']));
        $participant = DB::table('exam_participants')->insertGetId(array_replace($f['row'], ['student_id' => $student, 'enrollment_id' => $enrollment, 'identity_snapshot' => '{"student_code":"ST000002","full_name":"Synthetic Student","dob":"2010-01-01"}']));
        DB::table('student_results')->insert(array_replace($f['studentRow'], ['participant_id' => $participant, 'identity_snapshot' => '{"student_code":"ST000002","full_name":"Synthetic Student","dob":"2010-01-01"}'], $this->passValues()));
        $this->assertSame(2, StudentResult::where('rank_number', 1)->count());
        $model = StudentResult::findOrFail($f['studentResult']);
        $this->assertSame('1.0000', $model->weighted_grade_sum);
        $this->assertSame('1.00', $model->gpa_display);
        $this->assertSame(str_repeat('c', 32), $model->comparability_signature);
        $this->assertSame(['synthetic_fixture' => true], $model->comparability_snapshot);
        $this->assertSame(2, $model->resultRun->studentResults->count());
        $this->assertSame($f['class'], $model->examClass->id);
        $this->assertSame($f['participant'], $model->participant->id);
    }

    public function test_subject_constraints_unique_keys_scope_alignment_and_evidence(): void
    {
        $f = $this->resultFixture();
        foreach ([
            [['subject_max' => 0], 'ck_subject_results_totals'],
            [['subject_obtained' => -0.01], 'ck_subject_results_totals'],
            [['subject_obtained' => 100.01], 'ck_subject_results_totals'],
            [['component_passed' => 2], 'ck_subject_results_component_passed'],
            [['result_status' => 'Unknown'], 'ck_subject_results_result_status'],
            [['result_status' => 'Pass', 'subject_obtained' => 15], 'ck_subject_results_complete_grade'],
            [['result_status' => 'NG', 'subject_obtained' => 15, 'grade_code' => 'NG', 'grade_point' => 1], 'ck_subject_results_complete_grade'],
        ] as [$changes, $check]) {
            $this->rejected(fn () => DB::table('subject_results')->insert(array_replace($f['subjectRow'], $changes)), 3819, $check);
        }
        foreach ([
            [['student_result_id' => 99999], 'fk_subject_results_1'],
            [['participant_subject_id' => 99999], 'fk_subject_results_2'],
            [['submitted_mark_id' => 99999], 'fk_subject_results_3'],
            [['threshold_band_id' => 99999], 'fk_subject_results_4'],
        ] as [$changes, $fk]) {
            $this->rejected(fn () => DB::table('subject_results')->insert(array_replace($f['subjectRow'], $changes)), 1452, $fk);
        }
        $id = DB::table('subject_results')->insertGetId($f['subjectRow']);
        $this->rejected(fn () => DB::table('subject_results')->insert($f['subjectRow']), 1062, 'uq_subject_results_1');
        DB::table('subject_results')->where('id', $id)->update(['result_status' => 'NG', 'subject_obtained' => '15.00', 'grade_code' => 'NG']);
        $this->assertNull(SubjectResult::findOrFail($id)->grade_point);
        $model = SubjectResult::findOrFail($id);
        $this->assertSame($f['studentResult'], $model->studentResult->id);
        $this->assertSame($f['participantSubject'], $model->participantSubject->id);
        $this->assertSame($f['mark'], $model->submittedMark->id);
        $this->assertSame(['synthetic_fixture' => true], $model->configuration_snapshot);
        $this->assertSame('100.00', $model->subject_max);
        $other = $this->secondMarksScope($f);
        $submission = DB::table('marks_submissions')->insertGetId($this->submissionRow($other['batch'], $f['actor']));
        $mark = DB::table('submitted_marks')->insertGetId($this->snapshotRow($submission, $other['entry']));
        $this->rejected(fn () => DB::table('subject_results')->where('id', $id)->update(['submitted_mark_id' => $mark]), 1452, 'fk_subject_results_3');
        [$offering] = $this->scope($f['session'], 'Class 10');
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($f['exam'], $f['session'], $offering));
        $this->rejected(fn () => DB::table('student_results')->where('id', $f['studentResult'])->update(['exam_class_id' => $class]), 1452, 'fk_student_results_1');
        $this->rejected(fn () => DB::table('student_results')->insert(array_replace($f['studentRow'], ['participant_id' => 99999])), 1452, 'fk_student_results_2');
    }

    public function test_complete_revision_seals_existing_rows_and_blocks_late_assembly(): void
    {
        $f = $this->resultFixture();
        $subject = DB::table('subject_results')->insertGetId($f['subjectRow']);
        DB::table('result_runs')->where('id', $f['run'])->update(['status' => 'Complete', 'processed_at' => '2026-07-17 01:00:00']);
        $this->rejected(fn () => DB::table('student_results')->where('id', $f['studentResult'])->update(['identity_snapshot' => '{"changed":true}']), 1644, 'Student result revision is sealed');
        $this->rejected(fn () => DB::table('student_results')->where('id', $f['studentResult'])->delete(), 1644, 'Student result revision is sealed');
        $this->rejected(fn () => DB::table('student_results')->insert($f['studentRow']), 1644, 'Student results require an unsealed Running run');
        $this->rejected(fn () => DB::table('subject_results')->where('id', $subject)->update(['subject_obtained' => 1]), 1644, 'Subject result revision is sealed');
        $this->rejected(fn () => DB::table('subject_results')->where('id', $subject)->delete(), 1644, 'Subject result revision is sealed');
        $this->rejected(fn () => DB::table('subject_results')->insert($f['subjectRow']), 1644, 'Subject results require an unsealed Running run');
        $this->assertSame(1, StudentResult::count());
        $this->assertSame(1, SubjectResult::count());
        $migration = require database_path('migrations/'.self::RESULTS);
        try {
            $migration->down();
            $this->fail('Sealed result rollback must fail.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Rollback refused', $error->getMessage());
        }
    }
}
