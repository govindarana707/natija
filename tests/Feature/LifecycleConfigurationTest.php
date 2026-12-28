<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExaminationWorkflowTestCase;

class LifecycleConfigurationTest extends ExaminationWorkflowTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFile('2026_12_29_000100_create_lifecycle_configuration.php');
    }

    private function payload(string $kind): array
    {
        $class = DB::table('class_offerings')->where('id', $this->f['offering'])->value('class_id');

        return ['kind' => $kind, 'offering_id' => $this->f['offering'], 'expected_revision' => 1, 'confirmed' => 1, 'reason' => 'Explicit test configuration'] + ($kind === 'progression' ? ['rules' => [['class_id' => $class, 'is_final_class' => 1, 'next_class_id' => null]]] : ['exam_class_ids' => [$this->f['class']], 'final_exam_class_id' => $this->f['class']]);
    }

    public function test_admin_configuration_scope_revision_and_teacher_denial(): void
    {
        $url = '/admin/lifecycle-configuration';
        $this->get($url.'?offering_id='.$this->f['offering'])->assertOk()->assertSee('Not configured');
        $this->post($url, $this->payload('progression'))->assertRedirect();
        $this->post($url, $this->payload('progression'))->assertConflict();
        $this->post($url, array_replace($this->payload('year_end'), ['expected_revision' => 2]))->assertRedirect();
        $this->assertDatabaseCount('progression_policies', 1);
        $this->assertDatabaseCount('year_end_plans', 1);
        $this->assertDatabaseHas('class_offerings', ['id' => $this->f['offering'], 'lifecycle_configuration_revision' => 3]);
        $this->assertDatabaseCount('audit_events', 2);
        $teacher = User::forceCreate(['name' => 'Teacher', 'username' => 'scope.teacher', 'password' => 'synthetic-only', 'role' => 'Teacher', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($teacher)->withSession(['staff_auth_version' => 1]);
        $this->get($url)->assertForbidden();
        $this->post($url, $this->payload('year_end'))->assertForbidden();
    }

    public function test_cycle_out_of_scope_final_and_audit_failure_roll_back_configuration(): void
    {
        $url = '/admin/lifecycle-configuration';
        $data = $this->payload('progression');
        $id = $data['rules'][0]['class_id'];
        $other = DB::table('classes')->insertGetId(['name' => 'Other', 'name_normalized' => 'other']);
        $data['rules'] = [['class_id' => $id, 'is_final_class' => 0, 'next_class_id' => $other], ['class_id' => $other, 'is_final_class' => 0, 'next_class_id' => $id]];
        $this->post($url, $data)->assertUnprocessable();
        $this->post($url, array_replace($this->payload('year_end'), ['final_exam_class_id' => 99999]))->assertUnprocessable();
        DB::unprepared("CREATE TRIGGER test_config_audit_failure BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test rollback'");
        $this->post($url, $this->payload('progression'))->assertServerError();
        $this->assertDatabaseCount('progression_policies', 0);
        $this->assertDatabaseCount('class_progression_rules', 0);
        $this->assertDatabaseHas('class_offerings', ['id' => $this->f['offering'], 'lifecycle_configuration_revision' => 1]);
    }
}
