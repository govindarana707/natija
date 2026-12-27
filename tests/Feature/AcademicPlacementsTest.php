<?php

namespace Tests\Feature;

use App\Models\AcademicSession;
use App\Models\ClassOffering;
use App\Models\Cohort;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Section;
use App\Models\User;
use App\Services\Academic\AcademicStructureWrites;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicDatabaseTestCase;

class AcademicPlacementsTest extends AcademicDatabaseTestCase
{
    private User $admin;

    private AcademicSession $session;

    private SchoolClass $class;

    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_000200_create_academic_scopes_and_curriculum.php', '2026_12_22_001600_create_audit_events.php', '2026_12_23_000100_add_temporary_password_expiry_to_users.php'] as $file) {
            $this->migrateFile($file);
        }
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Test Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'scope.admin', 'password' => 'synthetic-password', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $this->session = AcademicSession::findOrFail($this->academicSession());
        $this->class = SchoolClass::create(['name' => 'Class 9', 'name_normalized' => 'class 9']);
        $this->section = Section::create(['name' => 'A', 'name_normalized' => 'a']);
    }

    private function offering(string $mode = 'Sectioned'): array
    {
        return ['session_id' => $this->session->id, 'class_id' => $this->class->id, 'section_mode' => $mode];
    }

    public function test_explicit_sectionless_scope_is_atomic_unique_and_has_no_fake_section(): void
    {
        $this->post('/admin/class-offerings', $this->offering('Sectionless'))->assertRedirect();
        $offering = ClassOffering::sole();
        $cohort = Cohort::sole();
        $this->assertNull($cohort->section_id);
        $this->assertSame(0, $cohort->section_key);
        $this->assertSame($offering->id, $cohort->class_offering_id);
        $this->assertDatabaseCount('sections', 1);
        $this->assertDatabaseCount('audit_events', 2);
        $this->postJson('/admin/class-offerings', $this->offering('Sectionless'))->assertUnprocessable();
        $this->postJson("/admin/class-offerings/{$offering->id}/cohorts", ['session_id' => $this->session->id, 'section_id' => null])->assertUnprocessable();
        $this->postJson("/admin/class-offerings/{$offering->id}/cohorts", ['session_id' => $this->session->id, 'section_id' => $this->section->id])->assertUnprocessable();
        $this->assertDatabaseCount('cohorts', 1);
        $this->assertDatabaseCount('audit_events', 2);
        $this->get('/admin/classes?session_id='.$this->session->id)->assertOk()->assertSee('Sectionless')->assertSee('1 matching / 1 cohorts')->assertSee('1 matching / 1 offerings');
    }

    public function test_sectioned_cohorts_validate_parent_scope_and_reject_mixed_modes_and_history_reuse(): void
    {
        $this->post('/admin/class-offerings', $this->offering())->assertRedirect();
        $offering = ClassOffering::sole();
        $body = ['session_id' => $this->session->id, 'section_id' => $this->section->id];
        $this->postJson("/admin/class-offerings/{$offering->id}/cohorts", array_replace($body, ['section_id' => null]))->assertUnprocessable();
        $this->postJson("/admin/class-offerings/{$offering->id}/cohorts", array_replace($body, ['section_id' => 0]))->assertUnprocessable();
        $other = $this->academicSession('2084');
        $this->postJson("/admin/class-offerings/{$offering->id}/cohorts", array_replace($body, ['session_id' => $other]))->assertNotFound();
        $this->post("/admin/class-offerings/{$offering->id}/cohorts", $body)->assertRedirect();
        $cohort = Cohort::sole();
        $cohort->status = 'Closed';
        $cohort->save();
        $this->postJson("/admin/class-offerings/{$offering->id}/cohorts", $body)->assertUnprocessable();
        $this->assertDatabaseCount('cohorts', 1);
        $this->assertSame('Closed', $cohort->fresh()->status);
        $this->get('/admin/classes?search=A&session_id='.$this->session->id)->assertOk()->assertSee('1 matching / 1 cohorts');
        $this->assertDatabaseCount('audit_events', 2);
    }

    public function test_closed_sessions_archived_masters_forged_fields_and_teacher_mutations_are_denied(): void
    {
        foreach (['Completed', 'Archived'] as $status) {
            $this->session->status = $status;
            $this->session->save();
            $this->postJson('/admin/class-offerings', $this->offering())->assertUnprocessable();
        }
        $this->session->status = 'Planned';
        $this->session->save();
        $this->class->is_active = false;
        $this->class->save();
        $this->postJson('/admin/class-offerings', $this->offering())->assertUnprocessable();
        $this->class->is_active = true;
        $this->class->save();
        foreach (['status' => 'Closed', 'id' => 999, 'active_mode' => 'Sectionless', 'created_at' => '2020-01-01'] as $key => $value) {
            $this->postJson('/admin/class-offerings', $this->offering() + [$key => $value])->assertUnprocessable();
        }
        $this->admin->role = 'Teacher';
        $this->admin->save();
        $this->postJson('/admin/class-offerings', $this->offering())->assertForbidden();
        $this->postJson('/admin/class-offerings/999/cohorts', ['session_id' => $this->session->id, 'section_id' => null])->assertForbidden();
        $this->assertDatabaseCount('class_offerings', 0);
        $this->assertDatabaseCount('cohorts', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_cohort_audit_failure_rolls_back_entire_sectionless_offering_and_first_audit(): void
    {
        DB::unprepared("CREATE TRIGGER test_reject_cohort_audit BEFORE INSERT ON audit_events FOR EACH ROW BEGIN IF NEW.entity_type='Cohort' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic cohort audit failure'; END IF; END");
        try {
            app(AcademicStructureWrites::class)->placement($this->admin->id, 1, null, $this->offering('Sectionless'));
            $this->fail('Expected failure.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Synthetic cohort audit failure', $e->getMessage());
        }
        $this->assertDatabaseCount('class_offerings', 0);
        $this->assertDatabaseCount('cohorts', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_new_session_filter_keeps_existing_master_choices_available(): void
    {
        $this->get('/admin/classes?session_id='.$this->session->id)->assertOk()
            ->assertViewHas('classes', fn ($records) => $records->total() === 0)
            ->assertViewHas('classChoices', fn ($records) => $records->sole()->id === $this->class->id)
            ->assertViewHas('sectionChoices', fn ($records) => $records->sole()->id === $this->section->id);
    }
}
