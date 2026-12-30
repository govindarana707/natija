<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationWorkflowTestCase;

class LifecycleConfigurationTest extends ExaminationWorkflowTestCase
{
    private function payload(): array
    {
        return ['class_id' => $this->f['offering'], 'expected_revision' => 1,
            'is_final_class' => 1, 'confirmed' => 1, 'reason' => 'Explicit test configuration'];
    }

    public function test_admin_configuration_scope_revision_and_teacher_denial(): void
    {
        $url = '/admin/lifecycle-configuration';
        $this->get($url.'?class_id='.$this->f['offering'])->assertOk()->assertSee('Class progression configuration');
        $this->post($url, $this->payload())->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $this->payload())->assertConflict();
        $this->assertDatabaseHas('classes', ['id' => $this->f['offering'], 'revision' => 2, 'is_final_class' => 1]);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'academic.progression_configured')->count());
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->get($url)->assertForbidden();
        $this->post($url, $this->payload())->assertForbidden();
    }

    public function test_unpublished_or_foreign_evidence_and_failed_audit_leave_configuration_intact(): void
    {
        $url = '/admin/lifecycle-configuration';
        $this->post($url, $this->payload() + ['progression_exam_class_id' => 99999])->assertNotFound();
        $this->post($url, $this->payload() + ['progression_exam_class_id' => $this->f['class']])->assertConflict();
        DB::unprepared("CREATE TRIGGER test_config_audit_failure BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test rollback'");
        $this->post($url, $this->payload())->assertServerError();
        $this->assertDatabaseHas('classes', ['id' => $this->f['offering'], 'revision' => 1, 'is_final_class' => 0, 'progression_exam_class_id' => null]);
    }
}
