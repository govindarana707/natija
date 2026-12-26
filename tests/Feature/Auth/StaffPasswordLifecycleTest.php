<?php

namespace Tests\Feature\Auth;

use App\Models\AuditEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\StaffLifecycleTestCase;

class StaffPasswordLifecycleTest extends StaffLifecycleTestCase
{
    private const NEW_PASSWORD = 'a fresh synthetic passphrase';

    private function change(string $current = self::CURRENT, string $password = self::NEW_PASSWORD)
    {
        return $this->from('/staff/password')->post('/staff/password', [
            'current_password' => $current, 'password' => $password, 'password_confirmation' => $password,
        ]);
    }

    public function test_permanent_change_requires_current_password_revokes_sessions_and_audits_no_secrets(): void
    {
        $user = $this->account();
        $this->signIn($user);
        $this->change('incorrect-current')->assertSessionHasErrors('current_password');
        $this->assertSame(0, AuditEvent::count());
        $oldHash = $user->fresh()->password;
        DB::table('sessions')->insert(['id' => 'synthetic-previous-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $oldId = session()->getId();
        $this->change()->assertRedirect(route('staff.home'))->assertSessionHas('staff_auth_version', 2);
        $fresh = $user->fresh();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $fresh->password));
        $this->assertFalse(Hash::check(self::CURRENT, $fresh->password));
        $this->assertNotSame($oldId, session()->getId());
        $this->assertFalse($fresh->must_change_password);
        $this->assertNull($fresh->temporary_password_expires_at);
        $this->assertNotNull($fresh->password_changed_at);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $event = AuditEvent::firstOrFail();
        $this->assertSame('staff.password_changed', $event->action);
        $this->assertSame($user->id, $event->actor_id);
        $json = json_encode($event->getAttributes());
        foreach ([self::CURRENT, self::NEW_PASSWORD, $oldHash, $fresh->password, $fresh->remember_token] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        $this->assertNull(session()->getOldInput('password'));
        $this->assertNull(session()->getOldInput('current_password'));
        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_first_change_clears_expiry_and_unlocks_portal_only_after_success(): void
    {
        $user = $this->account(['must_change_password' => true, 'temporary_password_expires_at' => now()->addHours(24)]);
        $this->signIn($user);
        $this->get('/admin/dashboard')->assertRedirect(route('staff.password-required'));
        $this->get('/staff/password-change-required')->assertOk()->assertSee('Current password');
        $this->change()->assertRedirect(route('staff.home'));
        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertNull($user->fresh()->temporary_password_expires_at);
        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_expired_and_missing_temporary_expiry_are_rejected_during_login_and_live_sessions(): void
    {
        $this->freezeTime();
        $user = $this->account(['must_change_password' => true, 'temporary_password_expires_at' => now()->addHours(24)]);
        $this->post('/login', ['identifier' => $user->username, 'password' => self::CURRENT])->assertRedirect(route('staff.password-required'));
        $this->travel(24)->hours();
        $this->get('/staff/password-change-required')->assertRedirect('/login');
        $this->assertGuest();
        $this->app['auth']->forgetGuards();
        $this->post('/login', ['identifier' => $user->username, 'password' => self::CURRENT])->assertSessionHasErrors('identifier');
        $user->forceFill(['temporary_password_expires_at' => null])->save();
        $this->app['auth']->forgetGuards();
        $this->post('/login', ['identifier' => $user->username, 'password' => self::CURRENT])->assertSessionHasErrors('identifier');
        $this->assertGuest();
        $this->assertSame(0, AuditEvent::count());
        $this->travelBack();
    }

    public function test_invalid_or_unverifiable_passwords_do_not_mutate_account_or_audit(): void
    {
        $user = $this->account();
        $this->signIn($user);
        $old = $user->fresh()->getAttributes();
        foreach (['short', self::CURRENT, str_repeat('x', 73)] as $password) {
            $this->change(self::CURRENT, $password)->assertSessionHasErrors('password');
        }
        $this->breachResponseStatus = 503;
        $this->change()->assertSessionHasErrors('password')->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.current_password');
        $this->assertSame($old, $user->fresh()->getAttributes());
        $this->assertSame(0, AuditEvent::count());
    }
}
