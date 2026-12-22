<?php

namespace Tests\Feature\Database;

use App\Models\ExamClass;
use App\Models\Examination;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ExaminationDatabaseTestCase;

class ExaminationScopesTest extends ExaminationDatabaseTestCase
{
    public function test_empty_rollback_reapplication_and_populated_guard(): void
    {
        $this->rollbackFile(self::CORE);
        $this->assertFalse(Schema::hasTable('exam_types'));
        $this->assertTrue(Schema::hasTable('grading_policies'));
        $this->migrateFile(self::CORE);
        $row = $this->examRow($this->academicSession());
        DB::table('examinations')->insert($row);
        $migration = require database_path('migrations/'.self::CORE);
        try {
            $migration->down();
            $this->fail('Populated rollback must fail.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Rollback refused', $error->getMessage());
        }
        $this->assertSame(1, Examination::count());
        $this->assertTrue(Schema::hasTable('exam_classes'));
    }

    public function test_examination_codes_session_names_checks_and_permanent_year_lock(): void
    {
        $session = $this->academicSession();
        $row = $this->examRow($session);
        foreach ([
            [['code' => 'EXM000000'], 'ck_examinations_code'],
            [['code' => 'exm000001'], 'ck_examinations_code'],
            [['ends_on' => '2026-06-01'], 'ck_examinations_dates'],
            [['symbol_bs_year' => 999], 'ck_examinations_year'],
            [['symbol_bs_year' => 10000], 'ck_examinations_year'],
            [['revision' => 0], 'ck_examinations_revision'],
            [['status' => 'Published'], 'ck_examinations_status'],
        ] as [$changes, $check]) {
            $this->rejected(fn () => DB::table('examinations')->insert(array_replace($row, $changes)), 3819, $check);
        }
        $id = DB::table('examinations')->insertGetId($row);
        $this->rejected(fn () => DB::table('examinations')->insert(array_replace($row, ['name_normalized' => 'second'])), 1062, 'uq_examinations_1');
        $this->rejected(fn () => DB::table('examinations')->insert(array_replace($row, ['code' => 'EXM000002'])), 1062, 'uq_examinations_2');
        $otherSession = $this->academicSession('2084');
        $this->rejected(fn () => DB::table('examinations')->insert(array_replace($row, ['session_id' => $otherSession])), 1062, 'uq_examinations_1');
        DB::table('examinations')->insert(array_replace($row, ['session_id' => $otherSession, 'code' => 'EXM000002']));
        $fresh = $this->examRow($session, 'EXM000003', 'Second Terminal');
        $this->rejected(fn () => DB::table('examinations')->insert(array_replace($fresh, ['session_id' => 99999])), 1452, 'fk_examinations_1');
        $this->rejected(fn () => DB::table('examinations')->insert(array_replace($fresh, ['exam_type_id' => 99999])), 1452, 'fk_examinations_2');
        $this->rejected(fn () => DB::table('exam_types')->insert(['name' => 'Terminal', 'name_normalized' => 'terminal']), 1062, 'uq_exam_types_1');
        $this->rejected(fn () => DB::table('exam_types')->where('id', $row['exam_type_id'])->update(['is_active' => 2]), 3819, 'ck_exam_types_is_active');
        $this->rejected(fn () => DB::table('examinations')->where('id', $id)->update(['code' => 'EXM000004']), 1644, 'Examination identity is immutable');
        DB::table('examinations')->where('id', $id)->update(['symbol_year_locked_at' => '2026-07-01 01:02:03.123456']);
        foreach (['symbol_bs_year' => 2084, 'symbol_year_locked_at' => null] as $column => $value) {
            $this->rejected(fn () => DB::table('examinations')->where('id', $id)->update([$column => $value]), 1644, 'Examination symbol year lock is permanent');
        }
        $exam = Examination::findOrFail($id);
        $this->assertInstanceOf(CarbonImmutable::class, $exam->starts_on);
        $this->assertSame('123456', $exam->symbol_year_locked_at->format('u'));
        $this->assertSame($session, $exam->session->id);
        $this->assertSame(2, $exam->examType->examinations->count());
        $this->assertFalse($exam->isFillable('code'));
        $this->assertFalse($exam->isFillable('symbol_year_locked_at'));
    }

    public function test_multiclass_alignment_confirmation_and_referenced_policy_immutability(): void
    {
        $session = $this->academicSession();
        [$offering] = $this->scope($session);
        [$otherOffering] = $this->scope($session, 'Class 10');
        $otherSession = $this->academicSession('2084');
        [$foreignOffering] = $this->scope($otherSession, 'Class 8');
        $exam = DB::table('examinations')->insertGetId($this->examRow($session));
        $row = $this->examClassRow($exam, $session, $offering);
        $id = DB::table('exam_classes')->insertGetId($row);
        DB::table('exam_classes')->insert($this->examClassRow($exam, $session, $otherOffering));
        $this->rejected(fn () => DB::table('exam_classes')->insert($row), 1062, 'uq_exam_classes_1');
        foreach ([
            [['exam_id' => 99999], 'fk_exam_classes_1'],
            [['class_offering_id' => $foreignOffering], 'fk_exam_classes_2'],
            [['grading_policy_id' => 99999], 'fk_exam_classes_3'],
            [['roster_confirmed_by' => 99999, 'roster_confirmed_at' => '2026-07-01 00:00:00'], 'fk_exam_classes_4'],
        ] as [$changes, $fk]) {
            $this->rejected(fn () => DB::table('exam_classes')->where('id', $id)->update($changes), 1452, $fk);
        }
        foreach (['configuration_revision', 'roster_revision', 'source_revision', 'grant_epoch'] as $column) {
            $this->rejected(fn () => DB::table('exam_classes')->where('id', $id)->update([$column => 0]), 3819, 'ck_exam_classes_versions');
        }
        $actor = $this->actor();
        $this->rejected(fn () => DB::table('exam_classes')->where('id', $id)->update(['roster_confirmed_by' => $actor]), 3819, 'ck_exam_classes_confirmation_pair');
        $this->rejected(fn () => DB::table('exam_classes')->where('id', $id)->update(['current_publication_id' => 123]), 3819, 'ck_exam_classes_publication_pending');
        DB::table('exam_classes')->where('id', $id)->update(['roster_confirmed_by' => $actor, 'roster_confirmed_at' => '2026-07-01 01:00:00.123456']);
        $this->rejected(fn () => DB::table('grading_policies')->where('id', $row['grading_policy_id'])->update(['policy_contract' => '{"changed":true}']), 1644, 'Referenced grading policy content is immutable');
        $this->rejected(fn () => DB::table('grading_policies')->where('id', $row['grading_policy_id'])->update(['name' => 'synthetic policy']), 1644, 'Referenced grading policy content is immutable');
        $this->rejected(fn () => DB::table('grading_policies')->where('id', $row['grading_policy_id'])->delete(), 1451, 'fk_exam_classes_3');
        $model = ExamClass::findOrFail($id);
        $this->assertSame(2, $model->examination->examClasses->count());
        $this->assertSame($offering, $model->classOffering->id);
        $this->assertSame($id, $model->classOffering->examClasses->sole()->id);
        $this->assertSame($session, $model->session->id);
        $this->assertSame(2, $model->gradingPolicy->examClasses->count());
        $this->assertSame($actor, $model->rosterConfirmedBy->id);
        $this->assertSame('123456', $model->roster_confirmed_at->format('u'));
    }
}
