<?php

namespace Tests\Feature;

use App\Models\ExamType;
use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Examinations\ExamTypes;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExaminationDatabaseTestCase;

class ExaminationTypesManagementTest extends ExaminationDatabaseTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->migrateFile('2026_12_22_001600_create_audit_events.php');
        $this->migrateFile('2026_12_23_000100_add_temporary_password_expiry_to_users.php');
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'exam.admin', 'password' => 'synthetic-password', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
    }

    public function test_types_normalize_deduplicate_and_protect_references(): void
    {
        $this->get('/admin/exam-types')->assertOk()->assertSee('No examination types match.');
        $this->post('/admin/exam-types', ['name' => ' First   Term '])->assertRedirect();
        $type = ExamType::sole();
        $this->assertSame('first term', $type->name_normalized);
        $this->postJson('/admin/exam-types', ['name' => 'FIRST TERM'])->assertUnprocessable();
        $this->patch('/admin/exam-types/'.$type->id, ['name' => 'Terminal'])->assertRedirect();
        $session = $this->academicSession();
        DB::table('examinations')->insert($this->examRow($session));
        $this->patchJson('/admin/exam-types/'.$type->id, ['name' => 'Rewritten'])->assertForbidden();
        $this->assertDatabaseCount('audit_events', 2);
        $this->get('/admin/exam-types?search=Terminal')->assertOk()->assertSee('1 matching / 1 types');
    }

    public function test_type_authorization_strict_inputs_and_atomic_audit(): void
    {
        $this->postJson('/admin/exam-types', ['name' => 'Bad', 'is_active' => false])->assertUnprocessable();
        $this->postJson('/admin/exam-types', ['name' => ['bad']])->assertUnprocessable();
        DB::unprepared("CREATE TRIGGER reject_exam_type_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic type audit failure'");
        try {
            app(ExamTypes::class)->save($this->admin->id, 1, null, ['name' => 'Terminal']);
            $this->fail('Expected rollback');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Synthetic type audit failure', $e->getMessage());
        }
        $this->assertDatabaseCount('exam_types', 0);
        $this->admin->role = 'Teacher';
        $this->admin->save();
        $this->get('/admin/exam-types')->assertForbidden();
        $this->postJson('/admin/exam-types', ['name' => 'Forbidden'])->assertForbidden();
    }
}
