<?php

namespace Tests\Feature\Database;

use App\Models\ExamParticipant;
use App\Models\ParticipantSubject;
use App\Models\ParticipantSymbol;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ExaminationDatabaseTestCase;

class ExaminationRosterTest extends ExaminationDatabaseTestCase
{
    private const CONFIGURATION = '2026_12_22_000600_create_exam_configuration_and_schedules.php';

    private const ROSTER = '2026_12_22_000700_create_exam_roster_and_symbols.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFile(self::CONFIGURATION);
        $this->migrateFile(self::ROSTER);
    }

    public function test_complete_schema_metadata_reverse_rollback_and_reapplication(): void
    {
        $database = DB::connection()->getDatabaseName();
        $this->assertSame(33, DB::table('information_schema.tables')->where('TABLE_SCHEMA', $database)->where('TABLE_TYPE', 'BASE TABLE')->count());
        $constraints = DB::table('information_schema.table_constraints')->where('CONSTRAINT_SCHEMA', $database);
        $this->assertSame(68, (clone $constraints)->where('CONSTRAINT_TYPE', 'CHECK')->where('ENFORCED', 'YES')->count());
        $this->assertSame(45, (clone $constraints)->where('CONSTRAINT_NAME', 'like', 'uq_%')->count());
        $this->assertSame(42, (clone $constraints)->where('CONSTRAINT_TYPE', 'FOREIGN KEY')->count());
        $this->assertSame(0, DB::table('information_schema.referential_constraints')->where('CONSTRAINT_SCHEMA', $database)->where(fn ($q) => $q->where('UPDATE_RULE', '<>', 'RESTRICT')->orWhere('DELETE_RULE', '<>', 'RESTRICT'))->count());
        $this->assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS timezone')->timezone);
        $this->assertSame(1, DB::selectOne('SELECT @@restrict_fk_on_non_standard_key AS enabled')->enabled);
        $tables = ['grading_policies', 'exam_types', 'examinations', 'exam_classes', 'exam_subjects', 'exam_schedules', 'exam_participants', 'participant_symbols', 'participant_subjects'];
        foreach ($tables as $table) {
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
        $symbol = DB::selectOne("SELECT COLLATION_NAME AS collation FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='participant_symbols' AND COLUMN_NAME='symbol'");
        $this->assertSame('utf8mb4_bin', $symbol->collation);
        $this->assertSame('STORED GENERATED', DB::selectOne("SELECT EXTRA AS extra FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='participant_symbols' AND COLUMN_NAME='current_guard'")->extra);
        $this->assertSame(6, DB::table('information_schema.triggers')->where('TRIGGER_SCHEMA', $database)->count());
        $files = ['2026_12_22_000450_create_grading_policies.php', self::CORE, self::CONFIGURATION, self::ROSTER];
        foreach (array_reverse($files) as $file) {
            $this->rollbackFile($file);
        }
        foreach ($tables as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->assertSame(2, DB::table('information_schema.triggers')->where('TRIGGER_SCHEMA', $database)->count());
        foreach ($files as $file) {
            $this->migrateFile($file);
        }
        $this->assertFalse(Schema::hasTable('grading_bands'));
        $this->assertFalse(Schema::hasTable('publications'));
    }

    public function test_single_participation_across_transfers_and_retained_identity_snapshot(): void
    {
        $f = $this->rosterFixture();
        $this->rejected(fn () => DB::table('exam_participants')->insert($f['row']), 1062, 'uq_exam_participants_1');
        [$otherOffering, $otherCohort] = $this->scope($f['session'], 'Class 10');
        $otherClass = DB::table('exam_classes')->insertGetId($this->examClassRow($f['exam'], $f['session'], $otherOffering));
        DB::table('enrollments')->where('id', $f['enrollment'])->update(['status' => 'Transferred', 'ends_on' => '2026-06-01']);
        $otherEnrollment = DB::table('enrollments')->insertGetId($this->enrollmentRow($f['session'], $otherOffering, $otherCohort, $f['student'], $f['actor']) + ['status' => 'Active', 'previous_enrollment_id' => $f['enrollment']]);
        $transferred = array_replace($f['row'], ['exam_class_id' => $otherClass, 'class_offering_id' => $otherOffering, 'cohort_id' => $otherCohort, 'enrollment_id' => $otherEnrollment]);
        $this->rejected(fn () => DB::table('exam_participants')->insert($transferred), 1062, 'uq_exam_participants_1');
        DB::table('exam_participants')->where('id', $f['participant'])->update(['roster_status' => 'Excluded']);
        $this->rejected(fn () => DB::table('exam_participants')->insert($transferred), 1062, 'uq_exam_participants_1');
        DB::table('students')->where('id', $f['student'])->update(['dob' => '2010-01-02']);
        $model = ExamParticipant::findOrFail($f['participant']);
        $this->assertSame('2010-01-01', $model->identity_snapshot['dob']);
        $this->assertSame('2010-01-02', $model->student->dob->format('Y-m-d'));
        $this->assertSame($f['enrollment'], $model->enrollment_id);
        $this->assertSame('Transferred', $model->enrollment->status);
        $this->assertSame($f['cohort'], $model->cohort->id);
        $this->assertSame($f['offering'], $model->classOffering->id);
        $this->assertSame($f['exam'], $model->examination->id);
        $this->assertSame($f['class'], $model->examClass->id);
        $this->assertSame($f['actor'], $model->recordedBy->id);
        $this->assertNull($model->roll_snapshot);
        $this->assertNull($model->currentSymbol);
        $this->assertSame(1, $model->student->examParticipants->count());
        $this->rejected(fn () => DB::table('enrollments')->where('id', $f['enrollment'])->delete(), 1451, 'fk_');
        $migration = require database_path('migrations/'.self::ROSTER);
        try {
            $migration->down();
            $this->fail('Historical participants must block rollback.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Rollback refused', $error->getMessage());
        }
        $this->assertSame(1, ExamParticipant::count());
        $this->assertTrue(Schema::hasTable('participant_symbols'));
    }

    public function test_participant_scope_and_snapshot_constraints(): void
    {
        $f = $this->rosterFixture();
        $otherStudent = $this->student('ST000002');
        foreach ([
            [['recorded_by' => 99999], 'fk_exam_participants_1'],
            [['exam_class_id' => 99999], 'fk_exam_participants_2'],
            [['exam_id' => 99999], 'fk_exam_participants_2'],
            [['enrollment_id' => 99999], 'fk_exam_participants_3'],
            [['student_id' => $otherStudent], 'fk_exam_participants_3'],
            [['cohort_id' => 99999], 'fk_exam_participants_3'],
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

    public function test_symbol_formats_current_uniqueness_and_permanent_correction_history(): void
    {
        $f = $this->rosterFixture();
        DB::table('exam_classes')->where('id', $f['class'])->update(['roster_confirmed_by' => $f['actor'], 'roster_confirmed_at' => '2026-06-30 01:00:00']);
        DB::table('examinations')->where('id', $f['exam'])->update(['symbol_year_locked_at' => '2026-06-30 01:00:00']);
        $row = ['participant_id' => $f['participant'], 'symbol' => '2083000001', 'allocation_mode' => 'Automatic', 'allocation_bs_year' => 2083, 'allocated_by' => $f['actor'], 'allocated_at' => '2026-06-30 01:00:00.123456'];
        $first = DB::table('participant_symbols')->insertGetId($row);
        $manual = array_replace($row, ['symbol' => 'CORRECTED-1', 'allocation_mode' => 'Manual', 'allocation_bs_year' => null]);
        $this->rejected(fn () => DB::table('participant_symbols')->insert($manual), 1062, 'uq_participant_symbols_2');
        foreach ([
            [['symbol' => '2084000002'], 'ck_participant_symbols_automatic'],
            [['symbol' => '2083000000'], 'ck_participant_symbols_automatic'],
            [['symbol' => '208300002'], 'ck_participant_symbols_automatic'],
            [['symbol' => '2083A00002'], 'ck_participant_symbols_automatic'],
            [['symbol' => '2083000003', 'allocation_bs_year' => null], 'ck_participant_symbols_automatic'],
            [['symbol' => '0999000001', 'allocation_bs_year' => 999], 'ck_participant_symbols_automatic'],
            [['symbol' => 'manual', 'allocation_mode' => 'Manual'], 'ck_participant_symbols_symbol_format'],
            [['symbol' => 'BAD_ID', 'allocation_mode' => 'Manual'], 'ck_participant_symbols_symbol_format'],
            [['symbol' => 'BAD ID', 'allocation_mode' => 'Manual'], 'ck_participant_symbols_symbol_format'],
            [['symbol' => 'UNKNOWN', 'allocation_mode' => 'Unknown'], 'ck_participant_symbols_allocation_mode'],
            [['symbol' => 'BOOLEAN', 'allocation_mode' => 'Manual', 'is_current' => 2], 'ck_participant_symbols_is_current'],
        ] as [$changes, $check]) {
            $this->rejected(fn () => DB::table('participant_symbols')->insert(array_replace($row, ['is_current' => 0, 'correction_reason' => 'Synthetic history'], $changes)), 3819, $check);
        }
        $this->rejected(fn () => DB::table('participant_symbols')->insert(array_replace($manual, ['symbol' => str_repeat('A', 31), 'is_current' => 0])), 1406, 'symbol');
        foreach (['participant_id' => 'fk_participant_symbols_1', 'allocated_by' => 'fk_participant_symbols_2'] as $column => $fk) {
            $this->rejected(fn () => DB::table('participant_symbols')->insert(array_replace($manual, ['is_current' => 0, $column => 99999])), 1452, $fk);
        }
        $this->rejected(fn () => DB::table('participant_symbols')->where('id', $first)->update(['symbol' => 'EDITED']), 1644, 'Symbol identity and allocation are immutable');
        $this->rejected(fn () => DB::table('participant_symbols')->where('id', $first)->update(['is_current' => 0]), 1644, 'Symbol retirement requires a correction reason');
        DB::beginTransaction();
        DB::table('participant_symbols')->where('id', $first)->update(['is_current' => 0, 'correction_reason' => 'Synthetic correction']);
        $this->rejected(fn () => DB::table('participant_symbols')->insert($row), 1062, 'uq_participant_symbols_1');
        DB::rollBack();
        $this->assertTrue(ParticipantSymbol::findOrFail($first)->is_current);
        $second = DB::transaction(function () use ($first, $manual) {
            DB::table('participant_symbols')->where('id', $first)->update(['is_current' => 0, 'correction_reason' => 'Synthetic correction']);

            return DB::table('participant_symbols')->insertGetId($manual);
        });
        $this->rejected(fn () => DB::table('participant_symbols')->insert(array_replace($row, ['is_current' => 0])), 1062, 'uq_participant_symbols_1');
        $this->rejected(fn () => DB::table('participant_symbols')->where('id', $first)->update(['is_current' => 1]), 1644, 'Retired symbol history cannot change or reactivate');
        $this->rejected(fn () => DB::table('participant_symbols')->where('id', $first)->delete(), 1644, 'Symbol reservations cannot be deleted');
        $this->rejected(fn () => DB::table('participant_symbols')->where('id', $first)->update(['correction_reason' => 'synthetic correction']), 1644, 'Retired symbol history cannot change or reactivate');
        foreach (['-', str_repeat('A', 30)] as $symbol) {
            DB::table('participant_symbols')->insert(array_replace($manual, ['symbol' => $symbol, 'is_current' => 0, 'correction_reason' => 'Synthetic retained boundary']));
        }
        $participant = ExamParticipant::findOrFail($f['participant']);
        $this->assertSame($second, $participant->currentSymbol->id);
        $this->assertSame(4, $participant->symbols->count());
        $this->assertNull(ParticipantSymbol::findOrFail($first)->current_guard);
        $this->assertSame($f['participant'], $participant->currentSymbol->participant->id);
        $this->assertSame($f['actor'], $participant->currentSymbol->allocatedBy->id);
        $this->assertSame('123456', $participant->currentSymbol->allocated_at->format('u'));
    }

    public function test_compulsory_optional_applicability_scope_choices_and_exclusion_reasons(): void
    {
        $f = $this->rosterFixture();
        [$foreignOffering, $foreignCohort] = $this->scope($f['session'], 'Class 10');
        $foreignClass = DB::table('exam_classes')->insertGetId($this->examClassRow($f['exam'], $f['session'], $foreignOffering));
        $foreignStudent = $this->student('ST000002');
        $foreignEnrollment = DB::table('enrollments')->insertGetId($this->enrollmentRow($f['session'], $foreignOffering, $foreignCohort, $foreignStudent, $f['actor']));
        $foreignParticipant = DB::table('exam_participants')->insertGetId(array_replace($f['row'], ['exam_class_id' => $foreignClass, 'class_offering_id' => $foreignOffering, 'cohort_id' => $foreignCohort, 'enrollment_id' => $foreignEnrollment, 'student_id' => $foreignStudent, 'identity_snapshot' => '{"student_code":"ST000002","full_name":"Synthetic Student","dob":"2010-01-01"}']));
        $foreignCurriculum = $this->subjectOffering($foreignOffering, 'COMP-10', 'Compulsory');
        $foreignSubject = DB::table('exam_subjects')->insertGetId($this->examSubjectRow($foreignClass, $foreignOffering, $foreignCurriculum));
        $row = ['participant_id' => $f['participant'], 'exam_class_id' => $f['class'], 'class_offering_id' => $f['offering'], 'cohort_id' => $f['cohort'], 'exam_subject_id' => $f['examSubject']];
        $compulsory = DB::table('participant_subjects')->insertGetId($row);
        $optional = $this->subjectOffering($f['offering'], 'OPT-9');
        $optionalExam = DB::table('exam_subjects')->insertGetId($this->examSubjectRow($f['class'], $f['offering'], $optional, 'Optional'));
        $choice = DB::table('enrollment_subject_choices')->insertGetId(['enrollment_id' => $f['enrollment'], 'class_offering_id' => $f['offering'], 'subject_offering_id' => $optional, 'selected_at' => '2026-06-01 00:00:00', 'selected_by' => $f['actor']]);
        $selected = DB::table('participant_subjects')->insertGetId(array_replace($row, ['exam_subject_id' => $optionalExam, 'choice_id' => $choice]));
        $this->rejected(fn () => DB::table('participant_subjects')->insert($row), 1062, 'uq_participant_subjects_1');
        $this->rejected(fn () => DB::table('participant_subjects')->where('id', $selected)->update(['participant_id' => 99999]), 1452, 'fk_participant_subjects_1');
        $this->rejected(fn () => DB::table('participant_subjects')->where('id', $selected)->update(['exam_subject_id' => 99999]), 1452, 'fk_participant_subjects_2');
        $this->rejected(fn () => DB::table('participant_subjects')->where('id', $selected)->update(['choice_id' => 99999]), 1452, 'fk_participant_subjects_3');
        $this->rejected(fn () => DB::table('participant_subjects')->where('id', $selected)->update(['participant_id' => $foreignParticipant]), 1452, 'fk_participant_subjects_1');
        $this->rejected(fn () => DB::table('participant_subjects')->where('id', $selected)->update(['exam_subject_id' => $foreignSubject]), 1452, 'fk_participant_subjects_2');
        $this->rejected(fn () => DB::table('participant_subjects')->where('id', $selected)->update(['is_applicable' => 0]), 3819, 'ck_participant_subjects_excluded_reason');
        $this->rejected(fn () => DB::table('participant_subjects')->where('id', $selected)->update(['is_applicable' => 2, 'reason' => 'Synthetic reason']), 3819, 'ck_participant_subjects_is_applicable');
        DB::table('participant_subjects')->where('id', $selected)->update(['is_applicable' => 0, 'reason' => 'Synthetic exclusion']);
        $model = ParticipantSubject::findOrFail($selected);
        $this->assertFalse($model->is_applicable);
        $this->assertSame($choice, $model->choice->id);
        $this->assertSame($selected, $model->choice->participantSubjects->sole()->id);
        $this->assertSame($f['class'], $model->examClass->id);
        $this->assertSame($f['cohort'], $model->cohort->id);
        $this->assertSame($f['offering'], $model->classOffering->id);
        $this->assertSame('Optional', $model->examSubject->requirement_kind);
        $this->assertSame(2, $model->participant->participantSubjects->count());
        $this->assertNull(ParticipantSubject::findOrFail($compulsory)->choice);
        $this->rejected(fn () => DB::table('enrollment_subject_choices')->where('id', $choice)->delete(), 1451, 'fk_participant_subjects_3');
    }
}
