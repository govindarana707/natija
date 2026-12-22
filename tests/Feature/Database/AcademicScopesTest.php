<?php

namespace Tests\Feature\Database;

use App\Models\ClassOffering;
use App\Models\Cohort;
use App\Models\SubjectOffering;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\AcademicDatabaseTestCase;

class AcademicScopesTest extends AcademicDatabaseTestCase
{
    private const MIGRATION = '2026_12_22_000200_create_academic_scopes_and_curriculum.php';

    public function test_migration_empty_rollback_reapplication_and_populated_guard(): void
    {
        $this->migrateFile(self::MIGRATION);
        $this->rollbackFile(self::MIGRATION);
        $this->assertFalse(Schema::hasTable('class_offerings'));
        $this->assertTrue(Schema::hasColumn('users', 'username'));
        $this->migrateFile(self::MIGRATION);
        $session = $this->academicSession();
        [$offering] = $this->scope($session);
        $migration = require database_path('migrations/'.self::MIGRATION);
        try {
            $migration->down();
            $this->fail('Populated rollback must not delete data.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Rollback refused', $error->getMessage());
        }
        $this->assertTrue(DB::table('class_offerings')->where('id', $offering)->exists());
    }

    public function test_sectionless_uniqueness_mode_conversion_and_retained_history(): void
    {
        $this->migrateFile(self::MIGRATION);
        [$offering, $cohort] = $this->scope($this->academicSession());
        $this->rejected(fn () => DB::table('cohorts')->insert(['class_offering_id' => $offering]), 1062, 'uq_cohorts_1');
        $section = DB::table('sections')->insertGetId(['name' => 'A', 'name_normalized' => 'a']);
        $this->rejected(fn () => DB::table('cohorts')->insert(['class_offering_id' => $offering, 'section_id' => $section]), 1452, 'fk_cohorts_3');
        $this->rejected(fn () => DB::table('class_offerings')->where('id', $offering)->update(['section_mode' => 'Sectioned']), 1451, 'fk_cohorts_3');
        DB::beginTransaction();
        DB::table('cohorts')->where('id', $cohort)->update(['status' => 'Closed']);
        DB::table('class_offerings')->where('id', $offering)->update(['section_mode' => 'Sectioned']);
        DB::rollBack();
        $this->assertSame('Active', DB::table('cohorts')->where('id', $cohort)->value('status'));
        $new = DB::transaction(function () use ($offering, $cohort, $section) {
            DB::table('cohorts')->where('id', $cohort)->update(['status' => 'Closed']);
            DB::table('class_offerings')->where('id', $offering)->update(['section_mode' => 'Sectioned']);

            return DB::table('cohorts')->insertGetId(['class_offering_id' => $offering, 'section_id' => $section]);
        });
        $this->assertNotSame($cohort, $new);
        $old = Cohort::findOrFail($cohort);
        $this->assertSame(0, $old->section_key);
        $this->assertNull($old->active_offering_id);
        $this->assertNull($old->active_mode);
        $this->rejected(fn () => DB::table('cohorts')->where('id', $cohort)->update(['status' => 'Active']), 1452, 'fk_cohorts_3');
        $otherClass = DB::table('classes')->insertGetId(['name' => 'Class 10', 'name_normalized' => 'class 10']);
        $otherOffering = DB::table('class_offerings')->insertGetId(['session_id' => $this->academicSession('2084'), 'class_id' => $otherClass]);
        $this->rejected(fn () => DB::table('cohorts')->insert(['class_offering_id' => $otherOffering, 'section_id' => 0, 'status' => 'Closed']), 1452, 'fk_cohorts_2');
        $this->assertSame(2, DB::table('cohorts')->count());
    }

    public function test_curriculum_keys_checks_foreign_keys_and_relationships(): void
    {
        $this->migrateFile(self::MIGRATION);
        $session = $this->academicSession();
        [$offering, $cohort, $class] = $this->scope($session);
        $subjectOffering = $this->subjectOffering($offering);
        $model = SubjectOffering::findOrFail($subjectOffering);
        $this->assertSame('4.00', $model->credit_hours);
        $this->assertTrue($model->is_active);
        $this->assertSame($offering, $model->classOffering->id);
        $this->assertSame($subjectOffering, $model->subject->subjectOfferings->sole()->id);
        $classOffering = ClassOffering::findOrFail($offering);
        $this->assertSame($session, $classOffering->session->id);
        $this->assertSame($offering, $classOffering->session->classOfferings->sole()->id);
        $this->assertSame($class, $classOffering->schoolClass->id);
        $this->assertSame($offering, $classOffering->schoolClass->classOfferings->sole()->id);
        $this->assertSame($cohort, $classOffering->cohorts->sole()->id);
        $this->assertSame($offering, Cohort::findOrFail($cohort)->classOffering->id);
        $this->assertNull(Cohort::findOrFail($cohort)->section);
        $this->rejected(fn () => DB::table('class_offerings')->insert(['session_id' => $session, 'class_id' => $class]), 1062, 'uq_class_offerings_1');
        $this->rejected(fn () => DB::table('subjects')->insert(['code' => 'MATH-9', 'name' => 'Duplicate']), 1062, 'uq_subjects_1');
        $this->rejected(fn () => DB::table('subject_offerings')->insert(['class_offering_id' => $offering, 'subject_id' => $model->subject_id, 'requirement_kind' => 'Compulsory', 'credit_hours' => 3]), 1062, 'uq_subject_offerings_1');
        foreach ([
            ['class_offerings', $offering, ['status' => 'Unknown'], 'ck_class_offerings_status'],
            ['class_offerings', $offering, ['section_mode' => 'Unknown'], 'ck_class_offerings_section_mode'],
            ['cohorts', $cohort, ['status' => 'Unknown'], 'ck_cohorts_status'],
            ['subjects', $model->subject_id, ['code' => ' math '], 'ck_subjects_canonical'],
            ['subjects', $model->subject_id, ['code' => 'math'], 'ck_subjects_canonical'],
            ['subjects', $model->subject_id, ['is_active' => 2], 'ck_subjects_is_active'],
            ['subject_offerings', $subjectOffering, ['requirement_kind' => 'Unknown'], 'ck_subject_offerings_requirement_kind'],
            ['subject_offerings', $subjectOffering, ['credit_hours' => 0], 'ck_subject_offerings_credits'],
            ['subject_offerings', $subjectOffering, ['is_active' => 2], 'ck_subject_offerings_is_active'],
        ] as [$table, $id, $changes, $constraint]) {
            $this->rejected(fn () => DB::table($table)->where('id', $id)->update($changes), 3819, $constraint);
        }
        foreach ([['class_offerings', $offering, 'session_id', 'fk_class_offerings_1'], ['class_offerings', $offering, 'class_id', 'fk_class_offerings_2'], ['cohorts', $cohort, 'class_offering_id', 'fk_cohorts_1'], ['subject_offerings', $subjectOffering, 'class_offering_id', 'fk_subject_offerings_1'], ['subject_offerings', $subjectOffering, 'subject_id', 'fk_subject_offerings_2']] as [$table, $id, $column, $fk]) {
            $this->rejected(fn () => DB::table($table)->where('id', $id)->update([$column => 99999]), 1452, $fk);
        }
        $this->rejected(fn () => DB::table('subjects')->where('id', $model->subject_id)->delete(), 1451, 'fk_subject_offerings_2');
    }
}
