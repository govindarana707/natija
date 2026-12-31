<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ExaminationWorkflowTestCase;

class LifecycleConfigurationSchemaTest extends ExaminationWorkflowTestCase
{
    public function test_integrated_lifecycle_storage_and_populated_rollback_refusal(): void
    {
        foreach (['year_end_plans', 'year_end_plan_exams', 'progression_policies', 'class_progression_rules'] as $legacy) {
            $this->assertFalse(Schema::hasTable($legacy));
        }
        $this->assertTrue(Schema::hasColumns('classes', ['is_final_class', 'progression_exam_class_id', 'revision']));
        $this->assertTrue(Schema::hasColumns('enrollments', ['previous_enrollment_id', 'change_kind', 'ends_on', 'change_reason']));
        $this->populatedRollbackRefused();
        $this->assertDatabaseHas('exam_classes', ['id' => $this->f['class'], 'class_id' => $this->f['offering']]);
        $this->assertDatabaseHas('enrollments', ['id' => $this->f['enrollment'], 'student_id' => $this->f['student']]);
    }

    public function test_selector_requires_current_published_evidence_and_forged_membership_is_rejected(): void
    {
        $data = ['class_id' => $this->f['offering'], 'expected_revision' => 1, 'progression_exam_class_id' => $this->f['class'],
            'is_final_class' => 1, 'confirmed' => 1, 'reason' => 'Synthetic final class'];
        $this->postJson('/admin/lifecycle-configuration', $data)->assertConflict();
        $this->postJson('/admin/lifecycle-configuration', $data + ['exam_class_ids' => [$this->f['class']]])->assertUnprocessable();
        $this->assertDatabaseHas('classes', ['id' => $this->f['offering'], 'revision' => 1, 'progression_exam_class_id' => null, 'is_final_class' => 0]);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_cross_class_foreign_target_and_stale_revision_are_rejected(): void
    {
        [$other] = $this->scope($this->f['session'], 'Class 10');
        $row = DB::table('classes')->where('id', $other);
        $this->rejected(fn () => $row->update(['progression_exam_class_id' => $this->f['class'], 'revision' => 2]), 1452, 'fk_classes_progression_exam');
        $this->rejected(fn () => $row->update(['is_final_class' => 1]), 1644, 'revision increment');
        $this->rejected(fn () => $row->update(['revision' => 2]), 1644, 'Unchanged');
        $row->update(['is_final_class' => 1, 'revision' => 2]);
        $this->assertSame(1, $row->value('is_final_class'));
        $this->assertNull($row->value('progression_exam_class_id'));
    }
}
