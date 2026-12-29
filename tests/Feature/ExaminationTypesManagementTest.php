<?php

namespace Tests\Feature;

use Tests\Support\CombinedTeacherFixtures;
use App\Models\Examination;
use App\Models\IdentifierSequence;
use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Examinations\CreateExamination;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExaminationDatabaseTestCase;

class ExaminationTypesManagementTest extends ExaminationDatabaseTestCase
{
    private User $admin;

    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'exam.admin', 'password' => 'synthetic-password', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $session = $this->academicSession();
        [$offering] = $this->scope($session);
        $policy = $this->policy();
        DB::table('grading_policies')->where('id', $policy)->update(['status' => 'Active', 'approved_by' => $this->admin->id, 'approved_at' => now()]);
        $this->payload = ['name' => 'First Terminal', 'session_id' => $session, 'type_code' => 'Terminal', 'starts_on' => '2026-07-01', 'ends_on' => '2026-07-15', 'symbol_bs_year' => 2083, 'class_ids' => [$offering], 'grading_policy_id' => $policy];
    }

    public function test_fixed_catalogue_and_scoped_names(): void
    {
        $this->get('/admin/exam-types')->assertNotFound();
        $this->post('/admin/exam-types', ['name' => 'Other'])->assertNotFound();
        $this->get('/admin/examinations')->assertOk()->assertSee('Unit Test')->assertSee('Final')->assertDontSee('Examination Types');
        foreach (['Terminal', 'Unit Test', 'Final'] as $type) {
            $this->post('/admin/examinations', array_replace($this->payload, ['type_code' => $type]))->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->assertSame(['Terminal','Unit Test','Final'],DB::table('examinations')->orderBy('id')->pluck('type_code')->all());
        foreach (['Terminal','Unit Test','Final'] as $type) {
            $this->get('/admin/examinations?type_code='.urlencode($type))->assertOk()->assertSee('1 matching / 3 examinations');
        }
        $this->getJson('/admin/examinations?type_code=Other')->assertUnprocessable();
        $this->rejected(fn () => DB::table('examinations')->update(['type_code' => 'Unknown']), 3819, 'ck_examinations_type');
        $this->assertDatabaseCount('exam_classes', 3);
    }
}
