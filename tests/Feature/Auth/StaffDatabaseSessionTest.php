<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\SecurityDatabaseTestCase;

class StaffDatabaseSessionTest extends SecurityDatabaseTestCase
{
    public function test_database_handler_persists_login_epoch_and_removes_the_rotated_session(): void
    {
        $this->migrateFile(self::ACCESS);
        config(['session.driver' => 'database', 'session.connection' => 'academic_testing']);
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app['auth']->forgetGuards();
        $user = User::forceCreate([
            'name' => 'Synthetic Staff', 'username' => 'test.staff', 'role' => 'Admin',
            'password' => Hash::make('synthetic-password-only'), 'must_change_password' => false,
        ]);
        $this->get('/login')->assertOk();
        $oldId = session()->getId();
        $this->assertNull(DB::table('sessions')->where('id', $oldId)->value('auth_version'));
        $this->withCookie(config('session.cookie'), $oldId);
        $this->post('/login', ['identifier' => 'test.staff', 'password' => 'synthetic-password-only'])
            ->assertRedirect(route('admin.dashboard'));
        $id = session()->getId();
        $this->assertNotSame($oldId, $id);
        $this->assertFalse(DB::table('sessions')->where('id', $oldId)->exists());
        $stored = DB::table('sessions')->where('id', $id)->first();
        $this->assertSame($user->id, $stored->user_id);
        $this->assertSame(1, $stored->auth_version);
        $this->withCookie(config('session.cookie'), $id);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertFalse(DB::table('sessions')->where('id', $id)->exists());
        $this->assertNull(DB::table('sessions')->where('id', session()->getId())->value('auth_version'));
    }
}
