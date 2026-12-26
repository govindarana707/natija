<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicDatabaseTestCase;

class TemporaryPasswordExpiryTest extends AcademicDatabaseTestCase
{
    private const MIGRATION = '2026_12_23_000100_add_temporary_password_expiry_to_users.php';

    public function test_amendment_preserves_accounts_and_round_trips_without_backfill(): void
    {
        $id = $this->actor();
        $before = (array) DB::table('users')->find($id);
        $this->migrateFile(self::MIGRATION);
        $after = (array) DB::table('users')->find($id);
        $this->assertNull($after['temporary_password_expires_at']);
        unset($after['temporary_password_expires_at']);
        $this->assertSame($before, $after);
        $this->rollbackFile(self::MIGRATION);
        $this->assertSame($before, (array) DB::table('users')->find($id));
        $this->migrateFile(self::MIGRATION);
    }

    public function test_expiry_is_utc_precise_and_fails_closed_at_the_exact_boundary(): void
    {
        $this->migrateFile(self::MIGRATION);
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
        $this->migrateFile(self::MIGRATION);
        $id = $this->actor();
        DB::table('users')->where('id', $id)->update(['temporary_password_expires_at' => now()->addHours(24)]);
        $this->rejected(fn () => DB::table('users')->where('id', $id)->update(['must_change_password' => 0]), 3819, 'ck_users_temporary_expiry');
        try {
            (require database_path('migrations/'.self::MIGRATION))->down();
            $this->fail('Expiry metadata must not be discarded.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('expiry metadata is in use', $error->getMessage());
        }
        DB::table('users')->where('id', $id)->update(['must_change_password' => 0, 'temporary_password_expires_at' => null]);
        $this->assertFalse(User::findOrFail($id)->temporaryPasswordIsExpired());
        $this->rollbackFile(self::MIGRATION);
    }
}
