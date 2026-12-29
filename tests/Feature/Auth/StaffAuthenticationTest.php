<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\CombinedStaffLifecycleTestCase;
use Tests\Support\CombinedTeacherFixtures;

class StaffAuthenticationTest extends CombinedStaffLifecycleTestCase
{
    private const PASSWORD = 'synthetic-password-only';

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFile('2026_12_23_000100_add_temporary_password_expiry_to_users.php');
    }

    private function staff(string $role = 'Admin', array $changes = []): User
    {
        $user = $this->account(array_replace([
            'name' => 'Synthetic Staff', 'username' => 'test.staff', 'email' => 'staff@example.test',
            'password' => Hash::make(self::PASSWORD), 'role' => $role,
            'status' => 'Active', 'must_change_password' => false,
            'temporary_password_expires_at' => ($changes['must_change_password'] ?? false) ? now()->addHours(24) : null,
        ], $changes));
        if ($role === 'Teacher') {
            CombinedTeacherFixtures::create([
                'user_id' => $user->id, 'teacher_code' => 'TCH0001', 'full_name' => 'Synthetic Teacher',
                'gender' => 'Test label', 'dob' => '1990-01-01', 'phone' => '0000000000',
                'email' => 'contact@example.test', 'address' => 'Test Address', 'qualification' => 'Test qualification',
                'designation' => 'Test teacher', 'joining_date' => '2025-01-01',
            ]);
        }

        return $user;
    }

    private function login(string $identifier = 'test.staff', string $password = self::PASSWORD)
    {
        $this->app['auth']->forgetGuards();

        return $this->from('/login')->post('/login', compact('identifier', 'password'));
    }

    public function test_admin_login_normalizes_identifier_rotates_session_and_logs_out_safely(): void
    {
        $user = $this->staff();
        $this->withSession(['sentinel' => 'before-login']);
        $this->get('/login')->assertOk()->assertSee('name="_token"', false)->assertSee('Staff Login');
        $oldId = session()->getId();
        $oldToken = session()->token();
        $this->login('  TEST.STAFF  ')->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('staff_auth_version', 1)->assertSessionMissing('_old_input.password');
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldId, session()->getId());
        $this->assertNotSame($oldToken, session()->token());
        $this->get('/admin/dashboard')->assertOk();
        $id = session()->getId();
        $token = session()->token();
        $this->post('/logout')->assertRedirect(route('preview.login'));
        $this->assertGuest();
        $this->assertNotSame($id, session()->getId());
        $this->assertNotSame($token, session()->token());
        $this->assertNull(session('sentinel'));
        $this->assertNull(session('staff_auth_version'));
        $this->get('/admin/dashboard')->assertRedirect(route('preview.login'));
    }

    public function test_registered_email_login_routes_teacher_and_rejects_cross_role_access(): void
    {
        $user = $this->staff('Teacher');
        $this->login('  STAFF@EXAMPLE.TEST  ')->assertRedirect(route('teacher.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->get('/teacher/dashboard')->assertOk();
        $this->get('/admin/dashboard')->assertForbidden();
        $this->post('/logout');
        $this->login('contact@example.test')->assertSessionHasErrors('identifier');
        $this->assertGuest();
    }

    public function test_unknown_wrong_password_disabled_and_unlinked_accounts_fail_generically(): void
    {
        $user = $this->staff();
        foreach ([['unknown.staff', self::PASSWORD], ['test.staff', 'incorrect-password']] as [$identifier, $password]) {
            $this->login($identifier, $password)->assertRedirect('/login')
                ->assertSessionHasErrors(['identifier' => 'The supplied credentials are invalid.'])
                ->assertSessionMissing('_old_input.password');
            $this->assertGuest();
        }
        $user->forceFill(['status' => 'Disabled'])->save();
        $this->login()->assertSessionHasErrors(['identifier' => 'The supplied credentials are invalid.']);
        $this->rejected(fn () => $user->forceFill(['status' => 'Active', 'role' => 'Teacher'])->save(), 3819, 'ck_users_teacher_profile');
        $this->login()->assertSessionHasErrors(['identifier' => 'The supplied credentials are invalid.']);
        $this->assertGuest();
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_temporary_password_accounts_cannot_bypass_the_required_change_gate(): void
    {
        $user = $this->staff('Teacher', ['must_change_password' => true]);
        $this->withSession(['url.intended' => '/admin/dashboard']);
        $this->login()->assertRedirect(route('staff.password-required'));
        $this->assertAuthenticatedAs($user);
        $this->get('/staff/password-change-required')->assertOk()->assertSee('Password change required');
        foreach (['/staff', '/teacher/dashboard', '/teacher/marks-entry', '/admin/dashboard', '/staff/accounts'] as $url) {
            $this->get($url)->assertRedirect(route('staff.password-required'));
        }
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_disabled_or_revoked_live_sessions_are_invalidated(): void
    {
        $user = $this->staff();
        $this->login()->assertRedirect(route('admin.dashboard'));
        $user->forceFill(['auth_version' => 2])->save();
        $this->app['auth']->forgetGuards();
        $this->get('/admin/dashboard')->assertRedirect('/login');
        $this->assertGuest();
        $this->login()->assertSessionHas('staff_auth_version', 2);
        $user->forceFill(['status' => 'Disabled'])->save();
        $this->app['auth']->forgetGuards();
        $this->get('/admin/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_login_throttles_normalized_identifiers_and_ip_spray(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->login($attempt % 2 ? '  UNKNOWN.STAFF ' : 'unknown.staff')->assertSessionHasErrors('identifier');
        }
        $this->login('UNKNOWN.STAFF')->assertStatus(429)->assertHeader('Retry-After');
        for ($attempt = 0; $attempt < 15; $attempt++) {
            $this->login('other.'.$attempt)->assertStatus(302);
        }
        $this->login('another.staff')->assertStatus(429);
        $this->assertGuest();
    }

    public function test_validation_csrf_and_public_student_access_are_preserved(): void
    {
        $this->staff();
        $this->from('/login')->post('/login', [])->assertSessionHasErrors(['identifier', 'password']);
        $this->login('test staff')->assertSessionHasErrors('identifier');
        $this->login('student@example.test')->assertSessionHasErrors('identifier');
        // Anonymous result-page HTTP access is covered by StudentPortalTest with its required examination schema.
        $this->assertGuest();
        // Laravel normally bypasses CSRF in tests. A local environment exercises the real middleware.
        $this->app['env'] = 'local';
        $this->post('/login', ['identifier' => 'test.staff', 'password' => self::PASSWORD])->assertStatus(419);
        $this->loginWithToken();
        $this->post('/logout')->assertStatus(419);
        $this->post('/logout', ['_token' => session()->token()])->assertRedirect('/login');
        $this->assertGuest();
    }

    private function loginWithToken(): void
    {
        $this->get('/login')->assertOk();
        $this->post('/login', ['identifier' => 'test.staff', 'password' => self::PASSWORD, '_token' => session()->token()])
            ->assertRedirect(route('admin.dashboard'));
    }
}
