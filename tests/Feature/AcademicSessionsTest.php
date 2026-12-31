<?php

namespace Tests\Feature;

use App\Authorization\AcademicRecordReads;
use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Academic\CreatePlannedSession;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\AcademicDatabaseTestCase;
use Tests\Support\CombinedTeacherFixtures;

class AcademicSessionsTest extends AcademicDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '0000', 'principal_name' => 'Synthetic Principal']);
    }

    private function admin(array $attributes = []): User
    {
        return User::forceCreate(array_replace(['name' => 'Synthetic Admin', 'username' => 'session.admin',
            'email' => null, 'password' => 'synthetic-test-password', 'role' => 'Admin', 'status' => 'Active',
            'must_change_password' => false, 'auth_version' => 1], $attributes));
    }

    private function signIn(User $user, int $version = 1): void
    {
        $this->actingAs($user)->withSession(['staff_auth_version' => $version]);
    }

    public function test_listing_projects_records_and_paginates_in_deterministic_order(): void
    {
        $this->signIn($this->admin());
        foreach (range(2070, 2086) as $label) {
            AcademicSession::create(['label' => (string) $label, 'starts_on' => '2026-04-14', 'ends_on' => '2027-04-13']);
        }
        $this->get('/admin/academic-sessions')->assertOk()->assertSeeInOrder(['2086', '2085', '2084'])
            ->assertSee('17 matching of 17 sessions')->assertSee('Next')->assertDontSee('Sample data')
            ->assertViewHas('sessions', function ($sessions) {
                $this->assertCount(15, $sessions);
                $this->assertSame(AcademicRecordReads::FIELDS[AcademicSession::class]['admin'], array_keys($sessions->first()->toArray()));

                return true;
            });
        $this->get('/admin/academic-sessions?page=2')->assertOk()->assertSee('Previous')
            ->assertSee('2071')->assertSee('2070')->assertDontSee('<th scope="row">2086</th>', false);
    }

    public function test_filters_counts_and_both_empty_states_are_accurate(): void
    {
        $this->signIn($this->admin());
        $this->get('/admin/academic-sessions')->assertOk()->assertSee('No academic sessions have been created.');
        AcademicSession::create(['label' => '2083', 'starts_on' => '2026-04-14', 'ends_on' => '2027-04-13']);
        AcademicSession::forceCreate(['label' => '2084', 'starts_on' => '2027-04-14', 'ends_on' => '2028-04-13', 'status' => 'Completed']);
        $this->get('/admin/academic-sessions?search=208&status=Planned')->assertOk()->assertSee('1 matching of 2 sessions')->assertViewHas('sessions', fn ($rows) => $rows->sole()->label === '2083');
        $this->get('/admin/academic-sessions?search=%25')->assertOk()->assertSee('No sessions match your filters.')->assertSee('0 matching of 2 sessions');
        $this->get('/admin/academic-sessions?page=99')->assertNotFound();
    }

    public function test_filters_reject_arrays_unknown_status_and_invalid_pages(): void
    {
        $this->signIn($this->admin());
        foreach ([['search' => ['forged']], ['search' => str_repeat('x', 31)], ['status' => 'Upcoming'], ['page' => 0], ['page' => 1000001]] as $query) {
            $this->getJson('/admin/academic-sessions?'.http_build_query($query))->assertUnprocessable();
        }
        $this->assertDatabaseCount('academic_sessions', 0);
    }

    public function test_guest_teacher_and_security_boundaries_cannot_read_listing(): void
    {
        $this->get('/admin/academic-sessions')->assertRedirect('/login');
        $user = $this->admin();
        $teacher = CombinedTeacherFixtures::account(['name' => 'Test Teacher', 'username' => 'read.only', 'password' => 'synthetic-only', 'role' => 'Teacher', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->signIn($teacher);
        $this->get('/admin/academic-sessions?role=Admin')->assertForbidden();
        foreach ([['status' => 'Disabled'], ['auth_version' => 2], ['must_change_password' => true, 'temporary_password_expires_at' => now()->addHour()]] as $change) {
            $user->forceFill(['role' => 'Admin', 'status' => 'Active', 'auth_version' => 1, 'must_change_password' => false, 'temporary_password_expires_at' => null])->save();
            $user->forceFill($change)->save();
            $this->signIn($user);
            $this->get('/admin/academic-sessions')->assertRedirect(isset($change['must_change_password']) ? '/staff/password-change-required' : '/login');
        }
        Auth::forgetGuards();
        $this->assertDatabaseCount('academic_sessions', 0);
    }

    public function test_production_restriction_is_preserved(): void
    {
        $this->signIn($this->admin());
        $this->app['env'] = 'production';
        $this->get('/admin/academic-sessions')->assertNotFound();
        $this->app['env'] = 'testing';
    }

    private function sessionInput(array $changes = []): array
    {
        return array_replace(['label' => '2083', 'starts_on' => '2026-04-14', 'ends_on' => '2027-04-13'], $changes);
    }

    public function test_creation_persists_only_planned_and_audits_actor_and_fields(): void
    {
        $actor = $this->admin();
        $this->signIn($actor);
        $this->post('/admin/academic-sessions', $this->sessionInput(['label' => ' 2083 ']))
            ->assertRedirect('/admin/academic-sessions')->assertSessionHas('sessionCreated');
        $session = AcademicSession::sole();
        $this->assertSame('2083', $session->label);
        $this->assertSame('Planned', $session->status);
        $this->assertNull($session->active_guard);
        $event = AuditEvent::sole();
        $this->assertSame($actor->id, $event->actor_id);
        $this->assertSame('Staff', $event->actor_kind);
        $this->assertSame('academic.session_created', $event->action);
        $this->assertSame($session->id, $event->entity_id);
        $this->assertSame('AcademicSession', $event->entity_type);
        $expected = $this->sessionInput() + ['status' => 'Planned'];
        $actual = $event->after_data;
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
        // Later B04.3 approval rejects overlapping Planned ranges, including shared endpoints.
        $this->post('/admin/academic-sessions', $this->sessionInput(['label' => '2084', 'starts_on' => '2027-04-14', 'ends_on' => '2027-04-14']))->assertRedirect();
        $this->assertDatabaseCount('academic_sessions', 2);
        $this->assertDatabaseCount('audit_events', 2);
        $this->get('/admin/academic-sessions')->assertOk()->assertSee('Add Session')->assertSee('Save Session')->assertDontSee('data-edit-session');
    }

    public function test_creation_validates_required_labels_dates_and_rejects_control_fields(): void
    {
        $this->signIn($this->admin());
        foreach ([['label' => '   '], ['label' => str_repeat('2', 31)], ['label' => ['2083']],
            ['label' => "2083\n2084"], ['starts_on' => '0000-01-01'], ['starts_on' => '2026-02-30'], ['starts_on' => ['2026-04-14']],
            ['ends_on' => '2026-04-13'], ['ends_on' => ''], ['status' => 'Active'], ['status' => null],
            ['id' => 999], ['active_guard' => 1], ['created_at' => '2020-01-01'], ['actor_id' => 99],
            ['auth_version' => 99], ['unexpected' => ['nested' => 'forged']]] as $change) {
            $this->postJson('/admin/academic-sessions', $this->sessionInput($change))->assertUnprocessable();
        }
        $this->postJson('/admin/academic-sessions', [])->assertUnprocessable()->assertJsonValidationErrors(['label', 'starts_on', 'ends_on']);
        $this->assertDatabaseCount('academic_sessions', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_duplicate_submissions_and_database_race_rejection_create_no_extra_audit(): void
    {
        $actor = $this->admin();
        $this->signIn($actor);
        $this->post('/admin/academic-sessions', $this->sessionInput())->assertRedirect();
        $this->postJson('/admin/academic-sessions', $this->sessionInput())->assertUnprocessable()->assertJsonValidationErrors('label');
        // Bypass the earlier request uniqueness check to exercise the concurrent-insert UQ fallback.
        try {
            app(CreatePlannedSession::class)->create($actor->id, 1, $this->sessionInput(['starts_on' => '2028-04-14', 'ends_on' => '2029-04-13']));
            $this->fail('Expected database duplicate rejection.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('label', $e->errors());
            $this->assertSame('sessionCreation', $e->errorBag);
        }
        $this->assertDatabaseCount('academic_sessions', 1);
        $this->assertDatabaseCount('audit_events', 1);
    }

    public function test_creation_denies_guest_teacher_and_invalid_staff_session_without_writes(): void
    {
        $this->post('/admin/academic-sessions', $this->sessionInput())->assertRedirect('/login');
        $actor = $this->admin();
        $teacher = CombinedTeacherFixtures::account(['name' => 'Test Teacher', 'username' => 'read.only', 'password' => 'synthetic-only', 'role' => 'Teacher', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->signIn($teacher);
        $this->postJson('/admin/academic-sessions', $this->sessionInput(['role' => 'Admin']))->assertForbidden();
        foreach ([['status' => 'Disabled'], ['auth_version' => 2], ['must_change_password' => true, 'temporary_password_expires_at' => now()->addHour()]] as $change) {
            $actor->forceFill(['role' => 'Admin', 'status' => 'Active', 'auth_version' => 1, 'must_change_password' => false, 'temporary_password_expires_at' => null])->save();
            $actor->forceFill($change)->save();
            $this->signIn($actor);
            $this->post('/admin/academic-sessions', $this->sessionInput())->assertRedirect(isset($change['must_change_password']) ? '/staff/password-change-required' : '/login');
        }
        try {
            app(CreatePlannedSession::class)->create($actor->id, 99, $this->sessionInput());
            $this->fail('Expected stale actor version denial.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertDatabaseCount('academic_sessions', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_validation_reopens_form_preserves_safe_values_and_production_denies_creation(): void
    {
        $this->signIn($this->admin());
        $this->from('/admin/academic-sessions')->post('/admin/academic-sessions', $this->sessionInput(['ends_on' => '']))
            ->assertRedirect('/admin/academic-sessions')->assertSessionHasErrors('ends_on', null, 'sessionCreation');
        $this->get('/admin/academic-sessions')->assertOk()->assertSee('data-open-session-editor')->assertSee('value="2083"', false);
        $this->from('/admin/academic-sessions')->post('/admin/academic-sessions', $this->sessionInput(['label' => ['forged']]))->assertRedirect();
        $this->get('/admin/academic-sessions')->assertOk();
        $this->app['env'] = 'production';
        $this->post('/admin/academic-sessions', $this->sessionInput())->assertStatus(419);
        $this->withSession(['_token' => 'synthetic-csrf-token']);
        $this->post('/admin/academic-sessions', $this->sessionInput(['_token' => 'synthetic-csrf-token']))->assertNotFound();
        $this->app['env'] = 'testing';
        $this->assertDatabaseCount('academic_sessions', 0);
    }

    public function test_audit_failure_rolls_back_session_creation(): void
    {
        $actor = $this->admin();
        DB::unprepared("CREATE TRIGGER test_reject_creation_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic audit failure'");
        try {
            app(CreatePlannedSession::class)->create($actor->id, 1, $this->sessionInput());
            $this->fail('Expected audit failure.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Synthetic audit failure', $e->getMessage());
        }
        $this->assertDatabaseCount('academic_sessions', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }
}
