<?php

namespace Tests\Feature\Database;

use App\Models\ExamSubject;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ExaminationDatabaseTestCase;

class ExaminationConfigurationTest extends ExaminationDatabaseTestCase
{
    public function test_schedule_storage_uses_the_integrated_baseline(): void
    {
        $this->assertFalse(Schema::hasTable('exam_schedules'));
        $this->assertTrue(Schema::hasColumns('exam_subjects', ['starts_at', 'ends_at', 'location', 'schedule_revision']));
        $this->assertTrue(Schema::hasTable('exam_classes'));
        $row = $this->fixture();
        DB::table('exam_subjects')->insert($row);
        $this->expectException(\RuntimeException::class);
        $migration = require glob(database_path('migrations/*ds09*'))[0];
        $this->assertSame('academic_testing', DB::getDefaultConnection());
        $migration->down();
    }

    public function test_component_modes_boundaries_null_pairs_and_generated_full_marks(): void
    {
        $row = $this->fixture();
        foreach ([
            [['practical_max' => null, 'practical_pass' => null, 'theory_pass' => 75], '75.00'],
            [['theory_max' => null, 'theory_pass' => null, 'practical_pass' => 25], '25.00'],
            [[], '100.00'],
        ] as [$changes, $expected]) {
            DB::beginTransaction();
            $id = DB::table('exam_subjects')->insertGetId(array_replace($row, $changes));
            $subject = ExamSubject::findOrFail($id);
            $this->assertSame($expected, $subject->full_marks);
            $this->assertSame('4.00', $subject->credit_hours);
            $this->assertFalse($subject->isFillable('full_marks'));
            DB::rollBack();
        }
        foreach ([
            [['theory_max' => null, 'theory_pass' => null, 'practical_max' => null, 'practical_pass' => null], 'ck_exam_subjects_has_component'],
            [['theory_max' => 0], 'ck_exam_subjects_theory'],
            [['theory_max' => -1], 'ck_exam_subjects_theory'],
            [['theory_pass' => null], 'ck_exam_subjects_theory'],
            [['theory_max' => null], 'ck_exam_subjects_theory'],
            [['theory_pass' => -0.01], 'ck_exam_subjects_theory'],
            [['theory_pass' => 75.01], 'ck_exam_subjects_theory'],
            [['practical_max' => 0], 'ck_exam_subjects_practical'],
            [['practical_max' => -1], 'ck_exam_subjects_practical'],
            [['practical_pass' => null], 'ck_exam_subjects_practical'],
            [['practical_max' => null], 'ck_exam_subjects_practical'],
            [['practical_pass' => -0.01], 'ck_exam_subjects_practical'],
            [['practical_pass' => 25.01], 'ck_exam_subjects_practical'],
            [['credit_hours' => 0], 'ck_exam_subjects_credits_revision'],
            [['revision' => 0], 'ck_exam_subjects_credits_revision'],
            [['requirement_kind' => 'Unknown'], 'ck_exam_subjects_requirement_kind'],
        ] as [$changes, $constraint]) {
            $this->rejected(fn () => DB::table('exam_subjects')->insert(array_replace($row, $changes)), 3819, $constraint);
        }
        $id = DB::table('exam_subjects')->insertGetId($row);
        $this->rejected(fn () => DB::table('exam_subjects')->where('id', $id)->update(['full_marks' => 1]), 3105, 'full_marks');
        $this->rejected(fn () => DB::table('exam_subjects')->insert($row), 1062, 'uq_exam_subjects_1');
        DB::table('exam_subjects')->where('id', $id)->update(['theory_max' => '80.00']);
        $this->assertSame('105.00', ExamSubject::findOrFail($id)->full_marks);
        $meta = DB::selectOne("SELECT IS_NULLABLE AS nullable, EXTRA AS extra FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='exam_subjects' AND COLUMN_NAME='full_marks'");
        $this->assertSame('NO', $meta->nullable);
        $this->assertSame('STORED GENERATED', $meta->extra);
    }

    public function test_scope_alignment_schedule_constraints_optional_location_and_snapshots(): void
    {
        $row = $this->fixture();
        $subject = DB::table('exam_subjects')->insertGetId($row);
        $examClass = DB::table('exam_classes')->where('id', $row['exam_class_id'])->first();
        [$otherOffering] = $this->scope($examClass->session_id, 'Class 10');
        $otherClass = DB::table('exam_classes')->insertGetId($this->examClassRow($examClass->exam_id, $examClass->session_id, $otherOffering));
        $otherSubject = $this->subject($otherOffering, 'MATH-10');
        $this->rejected(fn () => DB::table('exam_subjects')->insert(array_replace($row, ['exam_class_id' => $otherClass])), 1452, 'fk_exam_subjects_1');
        $this->rejected(fn () => DB::table('exam_subjects')->insert(array_replace($row, ['subject_id' => 999999])), 1452, 'fk_exam_subjects_2');
        $schedule = ['schedule_revision' => 1, 'starts_at' => '2026-07-01 04:15:00.123456', 'ends_at' => '2026-07-01 06:15:00.123456'];
        $id = $subject;
        DB::table('exam_subjects')->where('id', $id)->update($schedule);
        foreach ([['ends_at' => $schedule['starts_at']], ['ends_at' => '2026-07-01 01:00:00'], ['schedule_revision' => 0], ['starts_at' => null], ['ends_at' => null]] as $changes) {
            $this->rejected(fn () => DB::table('exam_subjects')->where('id', $id)->update($changes), 3819, 'ck_subject_schedule');
        }
        $model = ExamSubject::findOrFail($id);
        $this->assertNull($model->location);
        $this->assertInstanceOf(CarbonImmutable::class, $model->starts_at);
        $this->assertSame('123456', $model->starts_at->format('u'));
        $this->assertSame('10:00', $model->starts_at->setTimezone('Asia/Kathmandu')->format('H:i'));
        $model->location = 'Synthetic Hall';
        $model->save();
        $this->assertSame('Synthetic Hall', $model->fresh()->location);
        $this->assertSame($row['exam_class_id'], $model->examClass->id);
        $this->assertSame($row['class_id'], $model->schoolClass->id);
        $master = $model->subject->id;
        DB::table('subjects')->where('id', $master)->update(['name' => 'Changed master name']);
        $this->assertSame('Synthetic Subject', ExamSubject::findOrFail($subject)->name_snapshot);
        $this->assertFalse(Schema::hasColumn('exam_schedules', 'scheduled_on'));
        $this->rejected(fn () => DB::table('exam_classes')->where('id', $row['exam_class_id'])->delete(), 1451, 'fk_exam_subjects_1');
    }

    private function fixture(): array
    {
        $session = $this->academicSession();
        [$offering] = $this->scope($session);
        $exam = DB::table('examinations')->insertGetId($this->examRow($session));
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $session, $offering));
        $subject = $this->subject($offering, 'MATH-9', 'Compulsory');

        return $this->examSubjectRow($class, $offering, $subject);
    }
}
