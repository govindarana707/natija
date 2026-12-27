<?php

namespace Tests\Feature;

use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Section;
use App\Models\User;
use App\Services\Academic\AcademicStructureWrites;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\AcademicDatabaseTestCase;

class ClassesTest extends AcademicDatabaseTestCase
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

    public function test_master_listing_is_projected_filtered_paginated_and_empty_safe(): void
    {
        $this->get('/admin/classes')->assertOk()->assertSee('No classes match this selection.')->assertSee('No sections match this selection.');
        foreach (range(1, 16) as $number) {
            SchoolClass::create(['name' => 'Class '.$number, 'name_normalized' => 'class '.$number, 'display_order' => $number]);
        }
        $this->get('/admin/classes')->assertOk()->assertSee('16 matching / 16 classes')->assertSee('Next')
            ->assertViewHas('classes', function ($rows) {
                $this->assertCount(15, $rows);
                $this->assertArrayNotHasKey('name_normalized', $rows->first()->toArray());

                return true;
            });
        $this->get('/admin/classes?classes_page=2')->assertOk()->assertSee('Class 16');
        $this->get('/admin/classes?search=Class%2016')->assertOk()->assertSee('1 matching / 16 classes');
        $this->getJson('/admin/classes?search[]=forged')->assertUnprocessable();
        $this->getJson('/admin/classes?session_id=999')->assertUnprocessable();
        $this->get('/admin/classes?sections_page=999')->assertNotFound();
    }

    public function test_master_creation_editing_normalization_and_duplicate_rejection(): void
    {
        $this->post('/admin/academic-masters/class', ['name' => 'Class 9', 'display_order' => 9])->assertRedirect();
        $class = SchoolClass::sole();
        $this->assertSame('class 9', $class->name_normalized);
        $this->postJson('/admin/academic-masters/class', ['name' => ' CLASS   9 '])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->post('/admin/academic-masters/section', ['name' => 'A'])->assertRedirect();
        $section = Section::sole();
        $this->postJson('/admin/academic-masters/section', ['name' => 'a'])->assertUnprocessable();
        $this->get("/admin/academic-masters/class/{$class->id}/edit")->assertOk()->assertSee('Edit Class');
        $this->patch("/admin/academic-masters/class/{$class->id}", ['name' => 'Class 10', 'display_order' => 10])->assertRedirect();
        $this->patch("/admin/academic-masters/section/{$section->id}", ['name' => 'B'])->assertRedirect();
        $this->assertSame('Class 10', $class->fresh()->name);
        $this->assertSame('B', $section->fresh()->name);
        $this->assertDatabaseCount('audit_events', 4);
        $session = $this->academicSession();
        $offering = DB::table('class_offerings')->insertGetId(['session_id' => $session, 'class_id' => $class->id, 'section_mode' => 'Sectioned']);
        DB::table('cohorts')->insert(['class_offering_id' => $offering, 'section_id' => $section->id]);
        $this->patchJson("/admin/academic-masters/class/{$class->id}", ['name' => 'Rewritten'])->assertForbidden();
        $this->patchJson("/admin/academic-masters/section/{$section->id}", ['name' => 'Rewritten'])->assertForbidden();
        $this->get('/admin/classes?session_id='.$session)->assertOk()->assertSee('1 matching / 1 classes')->assertSee('Read-only');
        $this->assertDatabaseCount('audit_events', 4);
    }

    public function test_unapproved_fields_dates_roles_and_mutations_fail_closed(): void
    {
        foreach ([['name' => ''], ['name' => ['forged']], ['name' => str_repeat('x', 61)], ['name' => 'Class 9', 'is_active' => false],
            ['name' => 'Class 9', 'name_normalized' => 'forged'], ['name' => 'Class 9', 'display_order' => -1], ['name' => 'Class 9', 'id' => 99]] as $data) {
            $this->postJson('/admin/academic-masters/class', $data)->assertUnprocessable();
        }
        $this->admin->role = 'Teacher';
        $this->admin->save();
        $this->get('/admin/classes')->assertForbidden();
        $this->postJson('/admin/academic-masters/class', ['name' => 'Forged'])->assertForbidden();
        $this->postJson('/admin/academic-masters/section', ['name' => 'Forged'])->assertForbidden();
        $this->assertDatabaseCount('classes', 0);
        $this->assertDatabaseCount('sections', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_audit_failure_is_atomic_and_stale_admin_is_denied(): void
    {
        try {
            app(AcademicStructureWrites::class)->master($this->admin->id, 99, 'class', null, ['name' => 'Class 9']);
            $this->fail('Expected epoch denial.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        DB::unprepared("CREATE TRIGGER test_reject_master_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic audit failure'");
        try {
            app(AcademicStructureWrites::class)->master($this->admin->id, 1, 'section', null, ['name' => 'A']);
            $this->fail('Expected audit failure.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Synthetic audit failure', $e->getMessage());
        }
        $this->assertDatabaseCount('sections', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_production_and_guest_restrictions_are_preserved(): void
    {
        $this->app['env'] = 'production';
        $this->get('/admin/classes')->assertNotFound();
        $this->app['env'] = 'testing';
        Auth::logout();
        $this->get('/admin/classes')->assertRedirect('/login');
        $this->post('/admin/academic-masters/class', ['name' => 'Forged'])->assertRedirect('/login');
    }
}
