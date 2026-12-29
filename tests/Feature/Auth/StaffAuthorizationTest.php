<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\EnsureStaffSession;
use App\Models\AuditEvent;
use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Staff\StaffAccounts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\Support\CombinedStaffLifecycleTestCase;
use Tests\Support\CombinedTeacherFixtures;

class StaffAuthorizationTest extends CombinedStaffLifecycleTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test Address', 'phone' => '0000000000', 'principal_name' => 'Synthetic Principal']);
    }

    private function teacherAccount(): User
    {
        $user = $this->account(['username' => 'test.teacher', 'email' => null, 'role' => 'Teacher']);
        CombinedTeacherFixtures::create([
            'user_id' => $user->id, 'teacher_code' => 'TCH0001', 'full_name' => 'Synthetic Teacher', 'gender' => 'Test label',
            'dob' => '1990-01-01', 'phone' => '0000000000', 'email' => 'contact@example.test', 'address' => 'Test Address',
            'qualification' => 'Test qualification', 'designation' => 'Test teacher', 'joining_date' => '2025-01-01',
        ]);

        return $user;
    }

    public function test_roles_enforce_direct_portal_and_account_management_access(): void
    {
        $admin = $this->account();
        $teacher = $this->teacherAccount();
        foreach ([$admin, $teacher] as $user) {
            $this->signIn($user);
            $this->get('/admin/dashboard?role=Admin')->assertStatus($user->role === 'Admin' ? 200 : 403);
            $this->get('/teacher/dashboard')->assertStatus($user->role === 'Teacher' ? 200 : 403);
            $this->get('/staff/accounts')->assertStatus($user->role === 'Admin' ? 200 : 403);
            $this->get('/staff/password')->assertOk()->assertSee($user->username);
        }
    }

    public function test_teacher_mutations_return_403_in_html_and_json_without_account_or_audit_changes(): void
    {
        $victim = $this->account();
        $teacher = $this->teacherAccount();
        $before = User::orderBy('id')->get()->map(fn (User $user) => $user->getAttributes())->all();
        $this->signIn($teacher);
        $this->post('/staff/accounts', ['role' => 'Admin', 'username' => 'elevated.admin', 'name' => 'Synthetic Escalation'])->assertForbidden();
        $this->postJson('/staff/accounts', ['role' => 'Admin'])->assertForbidden();
        $this->post('/staff/accounts/'.$victim->id.'/reset', ['role' => 'Admin'])->assertForbidden();
        $this->postJson('/staff/accounts/'.$victim->id.'/status', ['status' => 'Disabled', 'role' => 'Admin'])->assertForbidden();
        $this->assertSame($before, User::orderBy('id')->get()->map(fn (User $user) => $user->getAttributes())->all());
        $this->assertSame(0, AuditEvent::count());
    }

    public function test_framework_policy_middleware_denies_cross_account_profile_and_password_targets(): void
    {
        // Test-only probes exercise real model binding and Laravel can middleware, not new application endpoints.
        Route::get('/_authorization/profile/{user}', fn (User $user) => response()->noContent())
            ->middleware(['web', 'auth', EnsureStaffSession::class, 'can:view,user']);
        Route::post('/_authorization/password/{user}', fn (User $user) => response()->noContent())
            ->middleware(['web', 'auth', EnsureStaffSession::class, 'can:updatePassword,user']);
        $admin = $this->account();
        $teacher = $this->teacherAccount();
        foreach ([[$admin, $teacher], [$teacher, $admin]] as [$actor, $other]) {
            $this->signIn($actor);
            $this->get('/_authorization/profile/'.$actor->id)->assertNoContent();
            $this->post('/_authorization/password/'.$actor->id)->assertNoContent();
            $this->get('/_authorization/profile/'.$other->id)->assertForbidden();
            $this->postJson('/_authorization/password/'.$other->id)->assertForbidden();
        }
        $this->assertSame(0, AuditEvent::count());
    }

    public function test_password_payload_cannot_select_a_victim_or_escalate_the_actor_role(): void
    {
        $victim = $this->account();
        $teacher = $this->teacherAccount();
        $before = $victim->getAttributes();
        $this->signIn($teacher);
        $password = 'an independent new teacher phrase';
        $this->post('/staff/password', [
            'current_password' => self::CURRENT, 'password' => $password, 'password_confirmation' => $password,
            'user_id' => $victim->id, 'id' => $victim->id, 'role' => 'Admin', 'auth_version' => 999,
        ])->assertRedirect(route('staff.home'))->assertSessionHas('staff_auth_version', 2);
        $this->assertSame($before, $victim->fresh()->getAttributes());
        $this->assertSame('Teacher', $teacher->fresh()->role);
        $this->assertTrue(Hash::check($password, $teacher->fresh()->password));
        $this->assertSame($teacher->id, AuditEvent::firstOrFail()->entity_id);
        $this->get('/admin/dashboard')->assertForbidden();
    }

    public function test_locked_account_service_rechecks_permissions_after_a_cached_admin_grant(): void
    {
        $actor = $this->account();
        $target = $this->account(['username' => 'other.admin', 'email' => null]);
        $this->signIn($actor);
        $before = $target->getAttributes();
        // Simulate an identity change after the request loaded its principal; this is not a role-change workflow.
        User::whereKey($actor->id)->update(['role' => 'Teacher'] + CombinedTeacherFixtures::profile(['teacher_code' => 'TCH0099']));
        try {
            app(StaffAccounts::class)->reset($actor->id, 1, $target->id);
            $this->fail('A stale role must not authorize a reset.');
        } catch (AuthorizationException $error) {
            $this->assertSame('This action is unauthorized.', $error->getMessage());
        }
        $this->assertSame($before, $target->fresh()->getAttributes());
        $this->assertSame(0, AuditEvent::count());
    }
}
