<?php

namespace Tests\Feature\Database;

use App\Models\GradingBand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ExaminationDatabaseTestCase;

class GradingBandsTest extends ExaminationDatabaseTestCase
{
    private const MIGRATION = '2026_12_22_000800_create_grading_bands.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFile(self::MIGRATION);
    }

    public function test_empty_rollback_reapplication_and_populated_guard(): void
    {
        $this->rollbackFile(self::MIGRATION);
        $this->assertFalse(Schema::hasTable('grading_bands'));
        $this->assertTrue(Schema::hasTable('grading_policies'));
        $this->migrateFile(self::MIGRATION);
        DB::table('grading_bands')->insert($this->row());
        $migration = require database_path('migrations/'.self::MIGRATION);
        try {
            $migration->down();
            $this->fail('Populated grading rollback must fail.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Rollback refused', $error->getMessage());
        }
        $this->assertSame(1, GradingBand::count());
    }

    public function test_boundaries_boolean_flags_unique_keys_and_ng_points(): void
    {
        $row = $this->row();
        foreach ([
            [['lower_percent' => -0.01], 'ck_grading_bands_bounds'],
            [['lower_percent' => 100], 'ck_grading_bands_bounds'],
            [['upper_percent' => 100.01, 'upper_inclusive' => 0], 'ck_grading_bands_bounds'],
            [['upper_inclusive' => 0], 'ck_grading_bands_top'],
            [['upper_percent' => 99], 'ck_grading_bands_top'],
            [['upper_inclusive' => 2, 'upper_percent' => 99], 'ck_grading_bands_top'],
            [['is_ng' => 2, 'grade_point' => null], 'ck_grading_bands_is_ng'],
            [['grade_point' => -0.01], 'ck_grading_bands_points'],
            [['grade_point' => null], 'ck_grading_bands_points'],
            [['grade_code' => 'NG'], 'ck_grading_bands_ng_code'],
            [['is_ng' => 1, 'grade_code' => 'NG'], 'ck_grading_bands_points'],
        ] as [$changes, $check]) {
            $this->rejected(fn () => DB::table('grading_bands')->insert(array_replace($row, $changes)), 3819, $check);
        }
        $id = DB::table('grading_bands')->insertGetId($row);
        $this->rejected(fn () => DB::table('grading_bands')->insert(array_replace($row, ['grade_code' => 'OTHER'])), 1062, 'uq_grading_bands_1');
        $this->rejected(fn () => DB::table('grading_bands')->insert(array_replace($row, ['lower_percent' => 50])), 1062, 'uq_grading_bands_2');
        $this->rejected(fn () => DB::table('grading_bands')->insert(array_replace($row, ['grading_policy_id' => 99999])), 1452, 'fk_grading_bands_1');
        $ng = DB::table('grading_bands')->insertGetId(array_replace($row, ['lower_percent' => 0, 'upper_percent' => 20, 'upper_inclusive' => 0, 'grade_code' => 'NG', 'grade_point' => null, 'is_ng' => 1]));
        $model = GradingBand::findOrFail($ng);
        $this->assertTrue($model->is_ng);
        $this->assertNull($model->grade_point);
        $this->assertFalse($model->upper_inclusive);
        $this->assertSame('0.00', $model->lower_percent);
        $this->assertSame('1.25', GradingBand::findOrFail($id)->grade_point);
        $this->assertSame(2, $model->gradingPolicy->bands->count());
        $this->rejected(fn () => DB::table('grading_policies')->where('id', $row['grading_policy_id'])->delete(), 1451, 'fk_grading_bands_1');
    }

    public function test_referenced_policy_bands_cannot_be_added_changed_or_deleted(): void
    {
        $row = $this->row();
        $id = DB::table('grading_bands')->insertGetId($row);
        $session = $this->academicSession();
        [$offering] = $this->scope($session);
        $exam = DB::table('examinations')->insertGetId($this->examRow($session));
        DB::table('exam_classes')->insert($this->examClassRow($exam, $session, $offering));
        $this->rejected(fn () => DB::table('grading_bands')->where('id', $id)->update(['grade_point' => 2]), 1644, 'Referenced grading bands are immutable');
        $this->rejected(fn () => DB::table('grading_bands')->where('id', $id)->delete(), 1644, 'Referenced grading bands are immutable');
        $this->rejected(fn () => DB::table('grading_bands')->insert(array_replace($row, ['lower_percent' => 0, 'upper_percent' => 20, 'upper_inclusive' => 0, 'grade_code' => 'NG', 'grade_point' => null, 'is_ng' => 1])), 1644, 'Referenced grading bands are immutable');
    }

    private function row(): array
    {
        return ['grading_policy_id' => $this->policy(), 'lower_percent' => 20, 'upper_percent' => 100, 'upper_inclusive' => 1, 'grade_code' => 'TEST', 'grade_point' => '1.25'];
    }
}
