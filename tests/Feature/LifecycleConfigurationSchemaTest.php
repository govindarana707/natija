<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ExaminationWorkflowTestCase;

class LifecycleConfigurationSchemaTest extends ExaminationWorkflowTestCase
{
    private const FILE = '2026_12_29_000100_create_lifecycle_configuration.php';

    public function test_additive_empty_rollback_and_remigration_preserve_existing_records(): void
    {
        $this->migrateFile(self::FILE);
        $this->assertNull(DB::table('class_offerings')->where('id', $this->f['offering'])->value('year_end_plan_id'));
        $this->assertSame(1, DB::table('class_offerings')->where('id', $this->f['offering'])->value('lifecycle_configuration_revision'));
        $this->rollbackFile(self::FILE);
        $this->assertFalse(Schema::hasTable('year_end_plans'));
        $this->assertDatabaseHas('students', ['id' => $this->f['student']]);
        $this->migrateFile(self::FILE);
        $this->assertTrue(Schema::hasTable('class_progression_rules'));
    }

    private function integrityRejected(callable $write): void
    {
        try {
            $write();
            $this->fail('Integrity violation accepted');
        } catch (QueryException $e) {
            $this->assertNotEmpty($e->errorInfo);
        }
    }

    public function test_sealing_requires_final_and_blocks_membership_changes_and_unapproved_bindings(): void
    {
        $this->migrateFile(self::FILE);
        $plan = DB::table('year_end_plans')->insertGetId(['class_offering_id' => $this->f['offering']]);
        $seal = fn () => DB::table('year_end_plans')->where('id', $plan)->update(['approved_by' => $this->admin->id, 'approved_at' => now()->addSecond()]);
        $this->integrityRejected($seal);
        $this->integrityRejected(fn () => DB::table('class_offerings')->where('id', $this->f['offering'])->update(['year_end_plan_id' => $plan, 'lifecycle_configuration_revision' => 2]));
        $member = ['year_end_plan_id' => $plan, 'class_offering_id' => $this->f['offering'], 'exam_class_id' => $this->f['class'], 'is_final' => 1];
        DB::table('year_end_plan_exams')->insert($member);
        $this->integrityRejected(fn () => DB::table('year_end_plan_exams')->insert($member));
        $exam = DB::table('examinations')->insertGetId($this->examRow($this->f['session'], 'EXM000002', 'Second required examination'));
        $ec = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $this->f['session'], $this->f['offering']));
        $second = array_replace($member, ['exam_class_id' => $ec]);
        $this->integrityRejected(fn () => DB::table('year_end_plan_exams')->insert($second));
        DB::table('year_end_plan_exams')->insert(array_replace($second, ['is_final' => 0]));
        $seal();
        $this->integrityRejected(fn () => DB::table('year_end_plan_exams')->where('year_end_plan_id', $plan)->delete());
        $this->integrityRejected(fn () => DB::table('year_end_plans')->where('id', $plan)->delete());
        $this->integrityRejected(fn () => DB::table('class_offerings')->where('id', $this->f['offering'])->update(['year_end_plan_id' => $plan]));
        DB::table('class_offerings')->where('id', $this->f['offering'])->update(['year_end_plan_id' => $plan, 'lifecycle_configuration_revision' => 2]);
        $migration = require database_path('migrations/'.self::FILE);
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_progression_self_target_conflict_and_exam_scope_are_integrity_rejected(): void
    {
        $this->migrateFile(self::FILE);
        $policy = DB::table('progression_policies')->insertGetId([]);
        $class = DB::table('class_offerings')->where('id', $this->f['offering'])->value('class_id');
        $row = ['progression_policy_id' => $policy, 'class_id' => $class, 'next_class_id' => $class, 'is_final_class' => 0];
        $this->integrityRejected(fn () => DB::table('class_progression_rules')->insert($row));
        DB::table('class_progression_rules')->insert(array_replace($row, ['next_class_id' => null, 'is_final_class' => 1]));
        DB::table('progression_policies')->where('id', $policy)->update(['approved_by' => $this->admin->id, 'approved_at' => now()->addSecond()]);
        $this->integrityRejected(fn () => DB::table('class_progression_rules')->where('progression_policy_id', $policy)->update(['is_final_class' => 0]));
        $otherClass = DB::table('classes')->insertGetId(['name' => 'Other Class', 'name_normalized' => 'other class']);
        $other = DB::table('class_offerings')->insertGetId(['session_id' => $this->f['session'], 'class_id' => $otherClass]);
        $plan = DB::table('year_end_plans')->insertGetId(['class_offering_id' => $other]);
        $this->integrityRejected(fn () => DB::table('year_end_plan_exams')->insert(['year_end_plan_id' => $plan, 'class_offering_id' => $other, 'exam_class_id' => $this->f['class'], 'is_final' => 1]));
    }
}
