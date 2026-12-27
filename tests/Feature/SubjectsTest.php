<?php

namespace Tests\Feature;

use App\Models\AcademicSession;
use App\Models\ClassOffering;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Section;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\User;
use Tests\Support\AcademicDatabaseTestCase;

class SubjectsTest extends AcademicDatabaseTestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_000200_create_academic_scopes_and_curriculum.php', '2026_12_22_001600_create_audit_events.php',
            '2026_12_23_000100_add_temporary_password_expiry_to_users.php'] as $file) {
            $this->migrateFile($file);
        }
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'class.admin', 'password' => 'synthetic-password',
            'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
    }

    public function test_subject_master_validation_normalization_history_and_authorization(): void
    {
        $this->post('/admin/academic-masters/subject', ['name' => 'Science', 'code' => ' sci-9 '])->assertRedirect();
        $subject = Subject::sole();
        $this->assertSame('SCI-9', $subject->code);
        $this->postJson('/admin/academic-masters/subject', ['name' => 'Other', 'code' => 'SCI-9'])->assertUnprocessable();
        $this->patch('/admin/academic-masters/subject/'.$subject->id, ['name' => 'Science revised', 'code' => 'SCI-09'])->assertRedirect();
        $this->get('/admin/subjects?search=SCI')->assertOk()->assertSee('Science revised');
        $this->postJson('/admin/academic-masters/subject', ['name' => 'Bad', 'code' => 'BAD', 'is_active' => false])->assertUnprocessable();
        $session = $this->academicSession();
        [$offering] = $this->scope($session);
        SubjectOffering::create(['class_offering_id' => $offering, 'subject_id' => $subject->id, 'requirement_kind' => 'Compulsory', 'credit_hours' => '4.00']);
        $this->patchJson('/admin/academic-masters/subject/'.$subject->id, ['name' => 'Changed', 'code' => 'NEW'])->assertForbidden();
        $this->admin->role = 'Teacher';
        $this->admin->save();
        $this->postJson('/admin/academic-masters/subject', ['name' => 'Forged', 'code' => 'FORGED'])->assertForbidden();
        $this->get('/admin/subjects')->assertForbidden();
        $this->assertDatabaseCount('subjects', 1);
        $this->assertDatabaseCount('audit_events', 2);
    }

    public function test_curriculum_scope_credit_duplicate_and_history_guards(): void
    {
        $subject = Subject::create(['name' => 'Science', 'code' => 'SCI']);
        $session = $this->academicSession();
        [$offering] = $this->scope($session);
        $data = ['subject_id' => $subject->id, 'session_id' => $session, 'class_offering_id' => $offering, 'requirement_kind' => 'Optional', 'credit_hours' => '4.25'];
        $this->post('/admin/subject-offerings', $data)->assertRedirect();
        $this->assertDatabaseHas('subject_offerings', ['credit_hours' => '4.25', 'requirement_kind' => 'Optional']);
        $this->postJson('/admin/subject-offerings', $data)->assertUnprocessable();
        foreach (['0', '-1', '1.234', '10000'] as $bad) {
            $this->postJson('/admin/subject-offerings', array_replace($data, ['credit_hours' => $bad]))->assertUnprocessable();
        }
        $other = $this->academicSession('2084');
        $this->postJson('/admin/subject-offerings', array_replace($data, ['session_id' => $other]))->assertNotFound();
        $this->postJson('/admin/subject-offerings', $data + ['is_active' => false])->assertUnprocessable();
        $this->get('/admin/subjects?session_id='.$session)->assertOk()->assertSee('4.25')->assertSee('Optional');
        $this->admin->role = 'Teacher';
        $this->admin->save();
        $this->postJson('/admin/subject-offerings', $data)->assertForbidden();
        $this->assertDatabaseCount('audit_events', 1);
    }

    public function test_academic_routes_integrate_without_rewriting_referenced_records(): void
    {
        $this->post('/admin/academic-sessions', ['label' => '2083', 'starts_on' => '2026-04-14', 'ends_on' => '2027-04-13'])->assertRedirect();
        $session = AcademicSession::sole();
        $this->post('/admin/academic-masters/class', ['name' => 'Class 9'])->assertRedirect();
        $this->post('/admin/academic-masters/section', ['name' => 'A'])->assertRedirect();
        $class = SchoolClass::sole();
        $section = Section::sole();
        $this->post('/admin/class-offerings', ['session_id' => $session->id, 'class_id' => $class->id, 'section_mode' => 'Sectioned'])->assertRedirect();
        $offering = ClassOffering::sole();
        $this->post('/admin/class-offerings/'.$offering->id.'/cohorts', ['session_id' => $session->id, 'section_id' => $section->id])->assertRedirect();
        $this->post('/admin/academic-masters/subject', ['name' => 'Science', 'code' => 'SCI'])->assertRedirect();
        $subject = Subject::sole();
        $this->post('/admin/subject-offerings', ['session_id' => $session->id, 'class_offering_id' => $offering->id, 'subject_id' => $subject->id, 'requirement_kind' => 'Compulsory', 'credit_hours' => '4.00'])->assertRedirect();
        $this->patchJson('/admin/academic-sessions/'.$session->id, ['label' => 'Changed', 'starts_on' => '2026-04-14', 'ends_on' => '2027-04-13'])->assertUnprocessable();
        $this->patchJson('/admin/academic-masters/subject/'.$subject->id, ['name' => 'Changed', 'code' => 'NEW'])->assertForbidden();
        $this->get('/admin/subjects?session_id='.$session->id.'&class_id='.$class->id)->assertOk()->assertSee('4.00');
        $this->assertDatabaseCount('audit_events', 7);
    }

    public function test_canonical_code_expansion_fails_validation_without_writes(): void
    {
        $this->postJson('/admin/academic-masters/subject', ['name' => 'Expansion', 'code' => str_repeat("\u{00df}", 30)])->assertUnprocessable();
        $this->assertDatabaseCount('subjects', 0);
        $this->assertDatabaseCount('audit_events',0);
    }
}
