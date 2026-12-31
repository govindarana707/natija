<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicDatabaseTestCase;

class TemporaryPasswordExpiryTest extends AcademicDatabaseTestCase
{
    public function test_expiry_is_utc_precise_and_fails_closed_at_the_exact_boundary(): void
    {
        $id = $this->actor();
        $this->travelTo(Carbon::parse('2026-12-23 10:00:00.123456', 'UTC'));
        $user = User::findOrFail($id);
        $this->assertTrue($user->temporaryPasswordIsExpired());
        $user->temporary_password_expires_at = now()->addHours(24);
        $user->save();
        $this->assertFalse($user->fresh()->temporaryPasswordIsExpired());
        $this->travelTo(Carbon::parse('2026-12-24 10:00:00.123455', 'UTC'));
        $this->assertFalse($user->fresh()->temporaryPasswordIsExpired());
        $this->travelTo(Carbon::parse('2026-12-24 10:00:00.123456', 'UTC'));
        $this->assertTrue($user->fresh()->temporaryPasswordIsExpired());
        $this->travelTo(Carbon::parse('2026-12-24 10:00:00.123457', 'UTC'));
        $this->assertTrue($user->fresh()->temporaryPasswordIsExpired());
        $this->assertSame('UTC', $user->fresh()->temporary_password_expires_at->timezoneName);
        $this->travelBack();
    }

    public function test_permanent_passwords_require_null_expiry_and_populated_rollback_is_refused(): void
    {
        $id = $this->actor();
        DB::table('users')->where('id', $id)->update(['temporary_password_expires_at' => now()->addHours(24)]);
        $this->rejected(fn () => DB::table('users')->where('id', $id)->update(['must_change_password' => 0]), 3819, 'ck_users_temporary_expiry');
        $this->populatedRollbackRefused();
        $this->assertNotNull(User::findOrFail($id)->temporary_password_expires_at);
        DB::table('users')->where('id', $id)->update(['must_change_password' => 0, 'temporary_password_expires_at' => null]);
        $this->assertFalse(User::findOrFail($id)->temporaryPasswordIsExpired());
    }
}
