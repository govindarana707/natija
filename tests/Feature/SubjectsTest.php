<?php

namespace Tests\Feature;

use App\Models\SchoolProfile;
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
}
