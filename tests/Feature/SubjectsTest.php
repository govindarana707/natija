<?php

namespace Tests\Feature;

use App\Models\SchoolProfile;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationDatabaseTestCase;

class SubjectsTest extends ExaminationDatabaseTestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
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
        $teacher = CombinedTeacherFixtures::create([]);
        $this->actingAs($teacher->user)->withSession(['staff_auth_version' => 1]);
        $this->postJson('/admin/academic-masters/subject', ['name' => 'Test', 'code' => 'SCI'])->assertForbidden();
        $this->get('/admin/subjects')->assertForbidden();
        $this->assertDatabaseCount('subjects', 1);
        $this->assertDatabaseCount('audit_events', 2);
    }

    public function test_compulsory_credit_and_snapshot_history_live_on_exam_subjects(): void
    {
        $session = $this->academicSession();
        [$class] = $this->scope($session);
        $subject = $this->subject($class);
        $exam = DB::table('examinations')->insertGetId($this->examRow($session));
        $scope = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $session, $class));
        $row = $this->examSubjectRow($scope, $class, $subject);
        $insert = fn ($values) => DB::table('exam_subjects')->insert(array_replace($row, $values));
        $this->rejected(fn () => $insert(['requirement_kind' => 'Optional']), 3819, 'ck_exam_subjects_requirement_kind');
        $this->rejected(fn () => $insert(['credit_hours' => '0.00']), 3819, 'ck_exam_subjects_credits_revision');
        $insert([]);
        $this->rejected(fn () => $insert([]), 1062, 'uq_exam_subjects_1');
        $this->rejected(fn () => DB::table('subjects')->where('id', $subject)->delete(), 1451, 'fk_exam_subjects_2');
        $this->patchJson('/admin/academic-masters/subject/'.$subject, ['name' => 'Renamed master', 'code' => 'MATH-9'])->assertForbidden();
        $this->assertDatabaseHas('exam_subjects', $row);
        $this->assertDatabaseHas('subjects', ['id' => $subject, 'code' => 'MATH-9', 'name' => 'Synthetic Subject']);
        $this->post('/admin/subject-offerings', ['subject_id' => $subject])->assertNotFound();
    }

    public function test_class_scope_controls_assignments_without_an_offering_or_optional_route(): void
    {
        $session = $this->academicSession();
        [$offering] = $this->scope($session);
        $this->post('/admin/academic-masters/subject', ['code' => 'sci-9', 'name' => 'Science'])->assertRedirect();
        $this->get('/admin/subjects?search=SCI')->assertOk()->assertSee('Science')->assertDontSee('Optional');
        $this->get('/admin/classes?session_id='.$session)->assertOk()->assertSee('Class 9');
        $this->getJson('/admin/subjects?search[]=forged')->assertUnprocessable();
        $this->assertDatabaseCount('subjects', 1);
        $this->assertDatabaseCount('teacher_assignments', 0);
        $this->assertDatabaseCount('audit_events', 1);
    }

    public function test_canonical_code_expansion_fails_validation_without_writes(): void
    {
        $this->postJson('/admin/academic-masters/subject', ['name' => 'Expansion', 'code' => str_repeat("\u{00df}", 30)])->assertUnprocessable();
        $this->assertDatabaseCount('subjects', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }
}
