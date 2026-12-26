<?php

namespace Tests\Feature\Auth;

use App\Authorization\StaffPermissions;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class StaffPermissionMatrixTest extends TestCase
{
    private function principal(string $role, int $id = 1, array $attributes = []): User
    {
        return (new User)->forceFill(array_replace([
            'id' => $id, 'role' => $role, 'status' => 'Active', 'auth_version' => 1, 'must_change_password' => false,
        ], $attributes));
    }

    public function test_explicit_role_matrix_and_unknown_abilities_deny_by_default(): void
    {
        foreach (['Admin', 'Teacher', 'Student', 'SuperAdmin', 'admin', ''] as $role) {
            $actor = $this->principal($role);
            $expected = ['access-admin-portal' => $role === 'Admin',
                'access-teacher-portal' => $role === 'Teacher', 'manage-staff-accounts' => $role === 'Admin'];
            foreach ($expected as $ability => $allowed) {
                $this->assertSame($allowed, Gate::forUser($actor)->allows($ability), $role.':'.$ability);
            }
            $this->assertFalse(Gate::forUser($actor)->allows('unregistered-permission'));
            $this->assertFalse(Gate::forUser($actor)->allows('publish-results'));
            $this->assertFalse(Gate::forUser($actor)->allows('delete', $actor));
            $this->assertFalse(Gate::forUser($actor)->allows('update', $actor));
        }
        $this->assertSame(['access-admin-portal', 'access-teacher-portal', 'manage-staff-accounts'], array_keys(StaffPermissions::ROLE_ABILITIES));
        $this->assertFalse(Gate::forUser(null)->allows('access-admin-portal'));
        $this->assertFalse(Gate::forUser(null)->allows('create', User::class));
    }

    public function test_own_account_policy_never_gives_admin_a_password_or_profile_ownership_bypass(): void
    {
        foreach (['Admin', 'Teacher'] as $role) {
            $actor = $this->principal($role);
            $other = $this->principal('Teacher', 2);
            $gate = Gate::forUser($actor);
            $this->assertTrue($gate->allows('view', $actor));
            $this->assertTrue($gate->allows('updatePassword', $actor));
            $this->assertFalse($gate->allows('view', $other));
            $this->assertFalse($gate->allows('updatePassword', $other));
            foreach (['viewAny', 'create'] as $ability) {
                $this->assertSame($role === 'Admin', $gate->allows($ability, User::class));
            }
            foreach (['resetPassword', 'updateStatus'] as $ability) {
                $this->assertSame($role === 'Admin', $gate->allows($ability, $other));
                $this->assertFalse($gate->allows($ability, $this->principal('Student', 3)));
            }
        }
        $empty = $this->principal('Admin');
        $empty->id = null;
        $this->assertFalse(Gate::forUser($empty)->allows('updatePassword', $empty));
        $this->assertFalse(Gate::forUser($empty)->allows('manage-staff-accounts'));
    }

    public function test_active_and_mandatory_password_boundaries_are_part_of_permission_evaluation(): void
    {
        $this->freezeTime();
        $temporary = $this->principal('Admin', 1, ['must_change_password' => true, 'temporary_password_expires_at' => now()->addHours(24)]);
        $this->assertTrue(Gate::forUser($temporary)->allows('updatePassword', $temporary));
        $this->assertFalse(Gate::forUser($temporary)->allows('view', $temporary));
        $this->assertFalse(Gate::forUser($temporary)->allows('manage-staff-accounts'));
        foreach ([['status' => 'Disabled'], ['role' => 'Student'], ['auth_version' => null], ['must_change_password' => null],
            ['must_change_password' => true, 'temporary_password_expires_at' => null],
            ['must_change_password' => true, 'temporary_password_expires_at' => now()]] as $attributes) {
            $actor = $this->principal('Admin', 1, $attributes);
            $this->assertFalse(Gate::forUser($actor)->allows('manage-staff-accounts'));
            $this->assertFalse(Gate::forUser($actor)->allows('updatePassword', $actor));
        }
        $this->travelBack();
    }

    public function test_authenticated_unsupported_roles_get_403_and_their_session_is_invalidated(): void
    {
        foreach ([false, true] as $json) {
            $this->actingAs($this->principal('Student'));
            $this->withSession(['staff_auth_version' => 1]);
            ($json ? $this->getJson('/admin/dashboard') : $this->get('/admin/dashboard'))->assertForbidden();
            $this->assertGuest();
            $this->assertNull(session('staff_auth_version'));
        }
    }
}
