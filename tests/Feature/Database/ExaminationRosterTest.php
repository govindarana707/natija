<?php

namespace Tests\Feature\Database;

use App\Models\ExamParticipant;
use App\Models\Mark;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ExaminationDatabaseTestCase;

class ExaminationRosterTest extends ExaminationDatabaseTestCase
{
    public function test_participants_and_compulsory_applicability_share_the_clean_baseline(): void
    {
        $this->assertFalse(Schema::hasTable('participant_symbols'));
        $this->assertTrue(Schema::hasColumns('exam_participants', ['symbol', 'allocated_by', 'allocation_mode', 'allocated_at', 'allocation_bs_year']));
        $this->assertSame('utf8mb4_bin', DB::selectOne("SELECT COLLATION_NAME AS collation_name FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='exam_participants' AND COLUMN_NAME='symbol'")->collation_name);
        $f = $this->rosterFixture();
        $this->rejected(fn () => DB::table('exam_participants')->insert($f['row']), 1062, 'uq_exam_participants_1');
        DB::table('exam_participants')->update(['roster_status' => 'Excluded']);
        $this->rejected(fn () => DB::table('exam_participants')->insert($f['row']), 1062, 'uq_exam_participants_1');
        DB::table('students')->update(['dob' => '2010-01-02']);
        $model = ExamParticipant::sole();
        $this->assertSame('2010-01-01', $model->identity_snapshot['dob']);
        $this->assertSame('2010-01-02', $model->student->dob->format('Y-m-d'));
        $this->assertSame($f['enrollment'], $model->enrollment_id);
        $this->assertSame($f['offering'], $model->schoolClass->id);
        $this->assertSame($f['exam'], $model->examination->id);
        $this->assertSame($f['class'], $model->examClass->id);
        $this->assertSame($f['actor'], $model->recordedBy->id);
        $this->rejected(fn () => DB::table('enrollments')->where('id', $f['enrollment'])->delete(), 1644, 'Permanent');
        $this->expectException(\RuntimeException::class);
        $migration = require glob(database_path('migrations/*ds09*'))[0];
        $this->assertSame('academic_testing', DB::getDefaultConnection());
        $migration->down();
    }

    public function test_participant_scope_and_snapshot_constraints(): void
    {
        $f = $this->rosterFixture();
        $otherStudent = $this->student('ST000002');
        $this->rejected(fn () => DB::table('exam_participants')->update(['class_id' => 99999]), 1644, 'Section label must match');
        foreach ([
            [['recorded_by' => 99999], 'fk_exam_participants_1'],
            [['exam_class_id' => 99999], 'fk_exam_participants_2'],
            [['exam_id' => 99999], 'fk_exam_participants_2'],
            [['enrollment_id' => 99999], 'fk_exam_participants_3'],
            [['student_id' => $otherStudent], 'fk_exam_participants_3'],

        ] as [$changes, $fk]) {
            $this->rejected(fn () => DB::table('exam_participants')->where('id', $f['participant'])->update($changes), 1452, $fk);
        }
        foreach ([
            [['roster_status' => 'Pending'], 'ck_exam_participants_roster_status'],
            [['reason' => ' '], 'ck_exam_participants_reason_revision'],
            [['roster_revision' => 0], 'ck_exam_participants_reason_revision'],
            [['roll_snapshot' => '01'], 'ck_exam_participants_roll_snapshot'],
        ] as [$changes, $check]) {
            $this->rejected(fn () => DB::table('exam_participants')->where('id', $f['participant'])->update($changes), 3819, $check);
        }
        $this->rejected(fn () => DB::table('exam_participants')->where('id', $f['participant'])->update(['identity_snapshot' => 'invalid json']), 3140, 'Invalid JSON');
    }

    public function test_allocation_formats_scope_provenance_and_participation_are_permanent(): void
    {
        $f = $this->rosterFixture();
        $row = ['symbol' => '2083000001', 'allocation_mode' => 'Automatic', 'allocation_bs_year' => 2083, 'allocated_by' => $f['actor'], 'allocated_at' => '2026-07-01 00:00:00.123456'];
        $participants = DB::table('exam_participants');
        foreach ([['symbol' => '2084000001'], ['symbol' => '2083000000'], ['symbol' => '208300002'], ['symbol' => '2083A00002'], ['allocation_bs_year' => null], ['symbol' => 'manual', 'allocation_mode' => 'Manual', 'allocation_bs_year' => null], ['symbol' => 'BAD_ID'], ['symbol' => 'BAD ID'], ['allocation_mode' => 'Unknown'], ['allocated_by' => null], ['symbol' => null]] as $bad) {
            $this->rejected(fn () => $participants->update(array_replace($row, $bad)), 3819, 'ck_participant_symbol');
        }
        $this->rejected(fn () => $participants->update(array_replace($row, ['allocated_by' => 99999])), 1452, 'fk_participant_allocator');
        DB::table('session_symbols')->insert(['session_id' => $f['session'], 'student_id' => $f['student'], 'symbol' => $row['symbol']]);
        $participants->update($row);
        foreach (['symbol' => '2083000002', 'allocated_by' => null, 'allocation_bs_year' => 2084, 'allocation_mode' => 'Manual', 'allocated_at' => now()] as $k => $v) {
            $this->rejected(fn () => $participants->update([$k => $v]), 1644, 'immutable');
        }
        $model = ExamParticipant::sole();
        $this->assertSame($f['actor'], $model->allocatedBy->id);
        $this->assertSame('123456', $model->allocated_at->format('u'));
        $otherExam = DB::table('examinations')->insertGetId($this->examRow($f['session'], 'EXM000002', 'Duplicate symbol scope'));
        $otherClass = DB::table('exam_classes')->insertGetId($this->examClassRow($otherExam, $f['session'], $f['offering']));
        $duplicate = array_replace($f['row'], $row, ['exam_id' => $otherExam, 'exam_class_id' => $otherClass]);
        DB::table('exam_participants')->insert($duplicate);
        $this->assertDatabaseCount('session_symbols', 1);
        $this->rejected(fn () => DB::table('session_symbols')->insert([
            'session_id' => $f['session'], 'student_id' => $f['student'], 'symbol' => '2083000002',
        ]), 1062, 'PRIMARY');
        $this->rejected(fn () => DB::table('session_symbols')->update(['symbol' => 'NEW']), 1644, 'immutable');
        $this->rejected(fn () => $participants->delete(), 1644, 'permanent');
    }

    public function test_compulsory_applicability_rejects_cross_class_participants_and_subjects(): void
    {
        $f = $this->rosterFixture();
        [$foreignOffering, $foreignCohort] = $this->scope($f['session'], 'Class 10');
        $foreignClass = DB::table('exam_classes')->insertGetId($this->examClassRow($f['exam'], $f['session'], $foreignOffering));
        $foreignStudent = $this->student('ST000002');
        $foreignEnrollment = DB::table('enrollments')->insertGetId($this->enrollmentRow($f['session'], $foreignOffering, $foreignCohort, $foreignStudent, $f['actor']));
        $foreignParticipant = DB::table('exam_participants')->insertGetId(array_replace($f['row'], ['exam_class_id' => $foreignClass, 'class_id' => $foreignOffering, 'section_label' => $foreignCohort, 'enrollment_id' => $foreignEnrollment, 'student_id' => $foreignStudent, 'identity_snapshot' => '{"student_code":"ST000002","full_name":"Synthetic Student","dob":"2010-01-01"}']));
        $foreignCurriculum = $this->subject($foreignOffering, 'COMP-10', 'Compulsory');
        $foreignSubject = DB::table('exam_subjects')->insertGetId($this->examSubjectRow($foreignClass, $foreignOffering, $foreignCurriculum));
        $row = ['participant_id' => $f['participant'], 'exam_class_id' => $f['class'], 'class_id' => $f['offering'], 'section_label' => $f['cohort'], 'exam_subject_id' => $f['examSubject']];
        $compulsory = DB::table('marks')->insertGetId($row);
        $this->rejected(fn () => DB::table('marks')->insert($row), 1062, 'uq_marks_scope');
        $this->rejected(fn () => DB::table('marks')->insert(array_replace($row, ['exam_subject_id' => $foreignSubject])), 1452, 'fk_mark_subject');
        $this->rejected(fn () => DB::table('marks')->insert(array_replace($row, ['participant_id' => $foreignParticipant])), 1452, 'fk_mark_owner');
        $this->assertFalse(Schema::hasTable('participant_subjects'));
        $this->assertFalse(Schema::hasColumn('marks', 'choice_id'));
        $this->assertSame($f['examSubject'], Mark::findOrFail($compulsory)->exam_subject_id);
    }
}
