<?php

namespace Tests\Feature;

use App\Models\SchoolProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\Ds04DatabaseTestCase;

class ClassesTest extends Ds04DatabaseTestCase
{
    private function staff(): User
    {
        SchoolProfile::create(['name' => 'Synthetic School', 'phone' => '000', 'address' => 'Synthetic address', 'principal_name' => 'Synthetic principal']);

        return User::forceCreate(['name' => 'Test Admin', 'username' => 'academic.test', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false,
            'auth_version' => 1, 'password' => 'synthetic-only']);
    }

    private function payload(): array
    {
        $this->actingAs($this->staff())->withSession(['staff_auth_version' => 1]);

        return ['name' => 'Grade 10', 'session_id' => $this->academicSession(), 'section_mode' => 'Sectionless', 'display_order' => 10];
    }

    public function test_listing_filters_orders_paginates_and_hides_internal_fields(): void
    {
        $payload = $this->payload();
        $this->get('/admin/classes')->assertOk()->assertViewHas('classes', fn ($page) => $page->total() === 0);
        foreach (range(1, 26) as $i) {
            $this->scope($payload['session_id'], 'Synthetic '.$i);
        }
        $this->get('/admin/classes')->assertOk()->assertViewHas('classes', fn ($page) => $page->total() === 26 && $page->count() === 25)->assertDontSee('name_normalized');
        $this->get('/admin/classes?page=2')->assertOk()->assertSee('Synthetic 26');
        $this->get('/admin/classes?search=Synthetic%2026')->assertOk()->assertViewHas('classes', fn ($page) => $page->total() === 1);
        $this->getJson('/admin/classes?search[]=x')->assertUnprocessable();
    }

    public function test_normalized_duplicates_revision_and_noop_updates(): void
    {
        $payload = $this->payload();
        $url = '/admin/academic-masters/class';
        $this->post($url, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($url, array_replace($payload, ['name' => ' GRADE   10 ']))->assertUnprocessable();
        $payload['expected_revision'] = 1;
        $this->patch($url.'/1', $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('audit_events', 1);
        $payload['name'] = 'Grade 11';
        $this->patch($url.'/1', $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('classes', ['name_normalized' => 'grade 11', 'revision' => 2]);
        $this->patchJson($url.'/1', $payload)->assertConflict();
        $this->assertDatabaseCount('audit_events', 2);
    }

    public function test_dates_modes_unapproved_fields_and_roles_fail_closed(): void
    {
        $payload = $this->payload();
        foreach ([['name' => ' '], ['name' => str_repeat('x', 61)], ['section_mode' => 'Mixed'], ['display_order' => -1], ['role' => 'Admin'], ['starts_on' => '2026-04-14'], ['status' => 'Active']] as $bad) {
            $this->postJson('/admin/academic-masters/class', array_replace($payload, $bad))->assertUnprocessable();
        }
        $this->delete('/admin/classes/1')->assertNotFound();
        CombinedTeacherFixtures::asTeacher(auth()->user());
        $this->get('/admin/classes')->assertForbidden();
        $this->assertDatabaseCount('classes', 0);
    }

    public function test_audit_failure_is_atomic_and_stale_admin_denied(): void
    {
        $payload = $this->payload();
        DB::unprepared("CREATE TRIGGER reject_master_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
        $this->postJson('/admin/academic-masters/class', $payload)->assertServerError();
        $this->withSession(['staff_auth_version' => 2])->post('/admin/academic-masters/class', $payload)->assertRedirect('/login');
        $this->assertDatabaseCount('classes', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_production_and_guest_restrictions_are_preserved(): void
    {
        $this->get('/admin/classes')->assertRedirect('/login');
        $this->payload();
        $this->app['env'] = 'production';
        $this->get('/admin/classes')->assertNotFound();
        $this->get('/admin/subjects')->assertNotFound();
        $this->assertDatabaseCount('classes', 0);
    }
}
