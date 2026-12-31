<?php

namespace Tests\Feature;

use App\Models\SchoolProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\Ds04DatabaseTestCase;

class AcademicPlacementsTest extends Ds04DatabaseTestCase
{
    private function staff(): User
    {
        SchoolProfile::create(['name' => 'Synthetic School', 'phone' => '000', 'address' => 'Synthetic address', 'principal_name' => 'Synthetic principal']);

        return User::forceCreate(['name' => 'Test Admin', 'username' => 'academic.test', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false,
            'auth_version' => 1, 'password' => 'synthetic-only']);
    }

    private function classInput(int $session, array $change = []): array
    {
        return array_replace(['session_id' => $session, 'name' => 'Level 9', 'section_mode' => 'Sectionless', 'display_order' => 3], $change);
    }

    public function test_sectionless_class_is_atomic_unique_and_needs_no_fake_section(): void
    {
        $this->actingAs($this->staff())->withSession(['staff_auth_version' => 1]);
        $data = $this->classInput($this->academicSession());
        $this->post('/admin/academic-masters/class', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('classes', $data);
        $this->assertDatabaseHas('audit_events', ['action' => 'academic.master_created']);
        $this->postJson('/admin/academic-masters/class', $data)->assertUnprocessable();
        $this->postJson('/admin/sections', ['name' => 'A'])->assertNotFound();
        $this->assertDatabaseCount('classes', 1);
        $this->assertDatabaseCount('audit_events', 1);
        $this->assertFalse(Schema::hasTable('sections'));
        $this->assertFalse(Schema::hasTable('cohorts'));
    }

    public function test_scalar_labels_require_matching_mode_and_cannot_retarget_history(): void
    {
        $id = $this->actor();
        $session = $this->academicSession();
        [$class,$label] = $this->scope($session, 'Grade 9', 'Sectioned');
        $row = $this->enrollmentRow($session, $class, $label, $this->student(), $id);
        $this->rejected(fn () => DB::table('enrollments')->insert(array_replace($row, ['section_label' => ''])), 1644, 'Section label');
        DB::table('enrollments')->insert($row);
        $this->rejected(fn () => DB::table('enrollments')->update(['section_label' => 'B']), 1644, 'immutable');
        $this->rejected(fn () => DB::table('classes')->where('id', $class)->update(['section_mode' => 'Sectionless', 'revision' => 2]), 1644, 'immutable');
        $this->assertDatabaseHas('enrollments', ['section_label' => 'A', 'roll_number' => '1']);
    }

    public function test_closed_years_forged_metadata_and_teacher_mutations_are_denied(): void
    {
        $actor = $this->staff();
        $this->actingAs($actor)->withSession(['staff_auth_version' => 1]);
        $session = $this->academicSession();
        $url = '/admin/academic-masters/class';
        foreach (['status' => 'Active', 'revision' => 1, 'id' => 987, 'section_id' => 1, 'teacher_user_id' => 1] as $field => $value) {
            $response = $this->postJson($url, $this->classInput($session, [$field => $value]));
            $this->assertSame(422, $response->getStatusCode(), $field.' '.$response->headers->get('Location'));
            $response->assertJsonValidationErrors('payload');
        }
        DB::table('academic_sessions')->update(['status' => 'Completed']);
        $this->postJson($url, $this->classInput($session))->assertConflict();
        CombinedTeacherFixtures::asTeacher($actor);
        $this->postJson($url, $this->classInput($session))->assertForbidden();
        $this->assertDatabaseCount('classes', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_audit_failure_rolls_back_class_and_revision(): void
    {
        $actor = $this->staff();
        $this->actingAs($actor)->withSession(['staff_auth_version' => 1]);
        $session = $this->academicSession();
        [$class] = $this->scope($session);
        DB::unprepared("CREATE TRIGGER refuse_class_log BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic rollback'");
        $this->postJson('/admin/academic-masters/class', $this->classInput($session))->assertServerError();
        $this->patchJson('/admin/academic-masters/class/'.$class, $this->classInput($session, ['expected_revision' => 1]))->assertServerError();
        $this->assertDatabaseHas('classes', ['id' => $class, 'revision' => 1, 'name' => 'Class 9']);
        $this->assertDatabaseCount('classes', 1);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_same_name_in_another_session_has_a_distinct_scope(): void
    {
        $this->actingAs($this->staff())->withSession(['staff_auth_version' => 1]);
        $a = $this->academicSession();
        $b = $this->academicSession('2084');
        foreach ([$a, $b] as $id) {
            $this->post('/admin/academic-masters/class', $this->classInput($id))->assertRedirect()->assertSessionHasNoErrors();
            $this->assertDatabaseHas('classes', ['name' => 'Level 9', 'session_id' => $id]);
        }
        $this->get('/admin/classes?session_id='.$a)->assertOk()->assertViewHas('classes', fn ($rows) => $rows->total() === 1 && $rows->first()->session_id === $a);
        $this->assertDatabaseCount('classes', 2);
    }
}
