<?php

namespace Tests\Feature\Auth;

use App\Models\AuditEvent;
use App\Models\SchoolProfile;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Staff\IssuedStaffCredential;
use App\Services\Staff\StaffAccounts;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\CombinedStaffLifecycleTestCase;
use Tests\Support\CombinedTeacherFixtures;

class StaffProvisioningTest extends CombinedStaffLifecycleTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test Address', 'phone' => '0000000000', 'principal_name' => 'Synthetic Principal']);
    }

    private function data(array $overrides = []): array
    {
        return array_replace(['name' => 'Synthetic New Admin', 'role' => 'Admin', 'username' => 'NEW.ADMIN', 'email' => ' New.Admin@Example.Test '], $overrides);
    }

    private function teacher(): Teacher
    {
        return CombinedTeacherFixtures::create([
            'teacher_code' => 'TCH0001', 'full_name' => 'Synthetic Teacher', 'gender' => 'Test label',
            'dob' => '1990-01-01', 'phone' => '0000000000', 'email' => 'contact@example.test',
            'address' => 'Test Address', 'qualification' => 'Test qualification', 'designation' => 'Test teacher', 'joining_date' => '2025-01-01',
        ]);
    }

    private function plain($response): string
    {
        preg_match('/data-temporary-credential>(.*?)<\/code>/s', $response->getContent(), $match);
        $this->assertArrayHasKey(1, $match);

        return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public function test_admin_provisioning_displays_only_once_and_never_persists_plaintext(): void
    {
        $this->freezeTime();
        $actor = $this->account();
        $this->signIn($actor);
        $response = $this->post('/staff/accounts', $this->data())->assertOk()->assertHeader('Pragma', 'no-cache');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $plain = $this->plain($response);
        $target = User::where('username', 'new.admin')->firstOrFail();
        $this->assertSame(24, strlen($plain));
        $this->assertTrue(Hash::check($plain, $target->password));
        $this->assertNotSame($plain, $target->password);
        $this->assertSame('new.admin@example.test', $target->email);
        $this->assertTrue($target->must_change_password);
        $this->assertTrue($target->temporary_password_expires_at->equalTo(now()->addHours(24)));
        $this->assertSame(1, $target->auth_version);
        $this->get('/staff/accounts')->assertOk()->assertDontSee($plain)->assertSee('Synthetic School');
        $this->get('/staff/accounts/'.$target->id.'/reset')->assertStatus(405);
        $audit = json_encode(DB::table('audit_events')->get());
        $this->assertStringNotContainsString($plain, $audit.json_encode(session()->all()));
        $this->assertStringNotContainsString($target->password, $audit);
        $this->assertSame('staff.account_provisioned', AuditEvent::firstOrFail()->action);
        $credential = new IssuedStaffCredential($target, 'synthetic once secret');
        $this->assertStringNotContainsString('synthetic once secret', json_encode($credential));
        $this->assertSame('synthetic once secret', $credential->takePassword());
        try {
            $credential->takePassword();
            $this->fail('Credential was displayed twice.');
        } catch (\LogicException $error) {
            $this->assertStringContainsString('already consumed', $error->getMessage());
        }
        try {
            serialize(new IssuedStaffCredential($target, 'not for persistence'));
            $this->fail('Credential was serializable.');
        } catch (\LogicException $error) {
            $this->assertStringContainsString('cannot be serialized', $error->getMessage());
        }
        $this->travelBack();
    }

    public function test_teacher_registration_creates_one_combined_identity_and_keeps_contact_email_private(): void
    {
        $actor = $this->account();
        $this->signIn($actor);
        $response = $this->post('/admin/teachers', ['full_name' => 'Synthetic Teacher', 'gender' => 'Synthetic', 'dob' => '1990-01-01', 'phone' => '000', 'email' => 'profile@example.test', 'address' => 'Synthetic address', 'qualification' => 'Synthetic degree', 'designation' => 'Teacher', 'joining_date' => '2025-01-01', 'username' => 'combined.teacher'])->assertOk();
        $plain = $this->plain($response);
        $teacher = Teacher::sole();
        $target = $teacher->user;
        $this->assertSame('Teacher', $target->role);
        $this->assertSame($teacher->full_name, $target->name);
        $this->assertNull($target->email);
        $this->assertSame('profile@example.test', $teacher->email);
        $this->assertTrue(Hash::check($plain, $target->password));
        $this->assertTrue($target->must_change_password);
        $this->assertTrue($target->temporary_password_expires_at->greaterThan(now()));
        $this->assertStringNotContainsString($plain, json_encode(session()->all()).json_encode(DB::table('audit_events')->get()));
        $this->post('/staff/accounts', $this->data(['username' => 'another.teacher', 'role' => 'Teacher', 'teacher_id' => $teacher->id, 'email' => null]))->assertSessionHasErrors('teacher_id');
        $this->post('/staff/accounts', $this->data(['username' => 'another.admin', 'teacher_id' => $teacher->id, 'email' => null]))->assertSessionHasErrors('teacher_id');
        $this->post('/staff/accounts', $this->data(['role' => 'Student', 'username' => 'student.account']))->assertSessionHasErrors('role');
        $this->post('/staff/accounts', $this->data(['role' => ['Admin', 'Teacher'], 'username' => 'invalid.role']))->assertSessionHasErrors('role');
        $this->assertSame(2, User::count());
        $this->assertSame(2, AuditEvent::count());
    }

    public function test_normalized_duplicate_usernames_emails_and_username_spaces_are_rejected(): void
    {
        $this->signIn($this->account());
        $this->post('/staff/accounts', $this->data(['username' => 'TEST.STAFF', 'email' => null]))->assertSessionHasErrors('username');
        $this->post('/staff/accounts', $this->data(['email' => ' STAFF@EXAMPLE.TEST ']))->assertSessionHasErrors('email');
        $this->post('/staff/accounts', $this->data(['username' => ' new.admin ']))->assertSessionHasErrors('username');
        $this->post('/staff/accounts', $this->data(['username' => 'bad@username']))->assertSessionHasErrors('username');
        $this->post('/staff/accounts', $this->data(['email' => ['not-an-email']]))->assertSessionHasErrors('email');
        $this->assertSame(1, User::count());
        $this->assertSame(0, AuditEvent::count());
    }

    public function test_admin_reset_refreshes_expiry_revokes_sessions_and_requires_first_change(): void
    {
        $this->freezeTime();
        $actor = $this->account();
        $target = $this->account(['username' => 'other.staff', 'email' => null, 'must_change_password' => true, 'temporary_password_expires_at' => now()]);
        DB::table('sessions')->insert(['id' => 'previous-target-session', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);
        $this->signIn($actor);
        $response = $this->post('/staff/accounts/'.$target->id.'/reset')->assertOk();
        $plain = $this->plain($response);
        $fresh = $target->fresh();
        $this->assertSame(2, $fresh->auth_version);
        $this->assertTrue($fresh->temporary_password_expires_at->equalTo(now()->addHours(24)));
        $this->assertTrue(Hash::check($plain, $fresh->password));
        $this->assertFalse(Hash::check(self::CURRENT, $fresh->password));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $target->id)->count());
        $this->assertSame('staff.temporary_password_reset', AuditEvent::firstOrFail()->action);
        $audit = json_encode(DB::table('audit_events')->get());
        foreach ([$plain, $fresh->password, $fresh->remember_token, self::CURRENT] as $secret) {
            $this->assertStringNotContainsString($secret, $audit);
        }
        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->post('/login', ['identifier' => $fresh->username, 'password' => $plain])->assertRedirect(route('staff.password-required'));
        $this->get('/admin/dashboard')->assertRedirect(route('staff.password-required'));
        $this->travelBack();
    }

    public function test_reset_keeps_disabled_accounts_disabled_and_self_reset_ends_the_admin_session(): void
    {
        $actor = $this->account();
        $target = $this->account(['username' => 'disabled.admin', 'email' => null, 'status' => 'Disabled']);
        $this->signIn($actor);
        $this->post('/staff/accounts/'.$target->id.'/reset')->assertOk();
        $this->assertSame('Disabled', $target->fresh()->status);
        $response = $this->post('/staff/accounts/'.$actor->id.'/reset')->assertOk();
        $plain = $this->plain($response);
        $this->assertGuest();
        $this->assertNull(session('staff_auth_version'));
        $this->assertSame(2, $actor->fresh()->auth_version);
        $this->assertTrue($actor->fresh()->must_change_password);
        $this->assertTrue(Hash::check($plain, $actor->fresh()->password));
        $this->get('/staff/accounts')->assertRedirect('/login');
        $this->app['auth']->forgetGuards();
        $this->post('/login', ['identifier' => $actor->username, 'password' => $plain])->assertRedirect(route('staff.password-required'));
        $this->assertSame(2, AuditEvent::count());
    }

    public function test_last_admin_is_protected_and_status_changes_revoke_sessions_without_role_replacement(): void
    {
        $actor = $this->account();
        $this->signIn($actor);
        $this->post('/staff/accounts/'.$actor->id.'/status', ['status' => 'Disabled'])->assertSessionHasErrors('account');
        $other = $this->account(['username' => 'other.admin', 'email' => null]);
        $this->post('/staff/accounts/'.$other->id.'/status', ['status' => 'Disabled', 'role' => 'Teacher'])->assertRedirect(route('staff.accounts'));
        $this->assertSame('Disabled', $other->fresh()->status);
        $this->assertSame('Admin', $other->fresh()->role);
        $this->assertSame(2, $other->fresh()->auth_version);
        $this->post('/staff/accounts/'.$actor->id.'/status', ['status' => 'Disabled'])->assertSessionHasErrors('account');
        $this->assertSame(1, User::where('role', 'Admin')->where('status', 'Active')->count());
        $this->assertSame(1, AuditEvent::count());
        $this->post('/staff/accounts/'.$other->id.'/status', ['status' => 'Active'])->assertRedirect(route('staff.accounts'));
        $this->post('/staff/accounts/'.$other->id.'/status', ['status' => ['Active']])->assertSessionHasErrors('status');
        $this->assertSame(2, User::where('role', 'Admin')->where('status', 'Active')->count());
        $this->post('/staff/accounts/'.$actor->id.'/status', ['status' => 'Disabled'])->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNull(session('staff_auth_version'));
        $this->assertSame(1, User::where('role', 'Admin')->where('status', 'Active')->count());
    }

    public function test_teacher_guest_and_stale_admin_cannot_manage_accounts(): void
    {
        $actor = $this->account(['role' => 'Teacher']);
        $this->signIn($actor);
        $this->get('/staff/accounts')->assertForbidden();
        $this->post('/staff/accounts', $this->data())->assertForbidden();
        $this->post('/staff/accounts/'.$actor->id.'/reset')->assertForbidden();
        $this->post('/staff/accounts/'.$actor->id.'/status', ['status' => 'Disabled'])->assertForbidden();
        $this->post('/logout');
        $this->get('/staff/accounts')->assertRedirect('/login');
        $stale = $this->account(['username' => 'stale.admin', 'email' => null]);
        $this->signIn($stale);
        $stale->forceFill(['auth_version' => 2])->save();
        $this->post('/staff/accounts', $this->data())->assertRedirect('/login');
        $this->assertSame(2, User::count());
        $this->assertSame(0, AuditEvent::count());
    }

    public function test_provider_and_audit_failures_roll_back_without_issuing_credentials(): void
    {
        $actor = $this->account();
        $this->signIn($actor);
        $this->breachResponseStatus = 503;
        $this->post('/staff/accounts', $this->data())->assertSessionHasErrors('password');
        $this->assertSame(1, User::count());
        $this->breachResponseStatus = 200;
        DB::unprepared("CREATE TRIGGER test_reject_account_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
        try {
            app(StaffAccounts::class)->provision($actor->id, 1, $this->data(['username' => 'new.admin', 'email' => null]));
            $this->fail('Account was committed without its audit.');
        } catch (QueryException $error) {
            $this->assertSame(1644, $error->errorInfo[1]);
        }
        $this->assertSame(1, User::count());
        $this->assertSame(0, AuditEvent::count());
    }

    public function test_unlinked_teacher_activation_and_missing_school_profile_fail_closed(): void
    {
        $actor = $this->account();
        $this->signIn($actor);
        $this->rejected(fn () => DB::table('users')->insert(['username' => 'unlinked.teacher', 'name' => 'Synthetic', 'password' => 'synthetic-not-a-credential', 'role' => 'Teacher', 'status' => 'Disabled']), 3819, 'ck_users_teacher_profile');
        // The isolated singleton has no dependents here. Do not invent a school row in the service.
        SchoolProfile::whereKey(1)->delete();
        $this->post('/staff/accounts', $this->data())->assertSessionHasErrors('account');
        $this->assertSame(1, User::count());
        $this->assertSame(0, AuditEvent::count());
    }
}
