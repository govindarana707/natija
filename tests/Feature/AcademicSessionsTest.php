<?php

namespace Tests\Feature;

use App\Authorization\AcademicRecordReads;
use App\Models\AcademicSession;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Tests\Support\AcademicDatabaseTestCase;

class AcademicSessionsTest extends AcademicDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFile('2026_12_23_000100_add_temporary_password_expiry_to_users.php');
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
        $user = $this->admin(['role' => 'Teacher']);
        $this->signIn($user);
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
}
