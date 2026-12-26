<?php

namespace Tests\Feature\Database;

use App\Models\ResultAccessGrant;
use App\Models\ResultLookupKey;
use App\Models\Session;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SecurityDatabaseTestCase;

class ResultAccessFoundationTest extends SecurityDatabaseTestCase
{
    public function test_session_preflight_rollback_preserves_rows_epochs_and_case_identity(): void
    {
        DB::table('sessions')->insert($this->sessionRow('orphan', 99999));
        $migration = require database_path('migrations/'.self::ACCESS);
        try {
            $migration->up();
            $this->fail('Orphan session users must block DDL.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('backfill', $e->getMessage());
        }
        $this->assertFalse(Schema::hasColumn('sessions', 'auth_version'));
        $this->assertFalse(Schema::hasTable('result_lookup_keys'));
        DB::table('sessions')->where('id', 'orphan')->delete();
        DB::table('sessions')->insert($this->sessionRow('preserved'));
        $this->migrateFile(self::ACCESS);
        $this->rollbackFile(self::ACCESS);
        $this->assertSame('synthetic-private-payload', DB::table('sessions')->value('payload'));
        $this->assertFalse(Schema::hasColumn('sessions', 'auth_version'));
        $this->migrateFile(self::ACCESS);
        DB::table('sessions')->where('id', 'preserved')->update(['auth_version' => 1]);
        try {
            $migration->down();
            $this->fail('Epoch data must block rollback.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('epochs', $e->getMessage());
        }
        DB::table('sessions')->where('id', 'preserved')->update(['auth_version' => null]);
        DB::table('sessions')->insert($this->sessionRow('Case-A'));
        DB::table('sessions')->insert($this->sessionRow('case-a'));
        try {
            $migration->down();
            $this->fail('Case collisions must block rollback.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('collide', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('result_access_grants'));
        $this->assertSame(3, DB::table('sessions')->count());
    }

    public function test_binary_lookup_versioning_uniqueness_references_and_hidden_digest(): void
    {
        $this->migrateFile(self::ACCESS);
        $f = $this->securityFixture();
        $row = $this->lookupRow($f);
        $id = DB::table('result_lookup_keys')->insertGetId($row);
        $this->rejected(fn () => DB::table('result_lookup_keys')->insert(array_replace($row, ['student_result_id' => $f['otherResult']])), 1062, 'uq_result_lookup_keys_1');
        $this->rejected(fn () => DB::table('result_lookup_keys')->insert(array_replace($row, ['lookup_digest' => str_repeat('b', 32)])), 1062, 'uq_result_lookup_keys_2');
        DB::table('result_lookup_keys')->insert(array_replace($row, ['key_version' => 'synthetic-v2']));
        foreach ([['publication_id' => 'fk_result_lookup_keys_1'], ['student_result_id' => 'fk_result_lookup_keys_2']] as $fields) {
            $field = array_key_first($fields);
            $this->rejected(fn () => DB::table('result_lookup_keys')->insert(array_replace($row, ['key_version' => 'synthetic-v3', $field => 99999])), 1452, $fields[$field]);
        }
        $this->rejected(fn () => DB::table('result_lookup_keys')->where('id', $id)->update(['identity_revision' => 0]), 3819, 'ck_result_lookup_keys_revision');
        $model = ResultLookupKey::findOrFail($id);
        $this->assertSame(str_repeat("\x80", 32), $model->lookup_digest);
        $this->assertArrayNotHasKey('lookup_digest', $model->toArray());
        $this->assertJson($model->toJson());
        $this->assertSame($f['publication'], $model->publication->id);
        $this->assertSame($f['studentResult'], $model->studentResult->id);
        $this->assertArrayNotHasKey('comparability_signature', $model->studentResult->toArray());
        $this->assertSame(2, $model->publication->lookupKeys->count());
        $migration = require database_path('migrations/'.self::ACCESS);
        try {
            $migration->down();
            $this->fail('Populated lookup index must block rollback.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Rollback refused', $e->getMessage());
        }
    }

    public function test_exact_grant_lifetime_revisions_session_binding_and_cleanup_cascades(): void
    {
        $this->migrateFile(self::ACCESS);
        $f = $this->securityFixture();
        DB::table('sessions')->insert($this->sessionRow('synthetic-guest'));
        $row = $this->grantRow($f);
        foreach ([['expires_at' => '2026-07-17 03:15:00.123455'], ['expires_at' => '2026-07-17 03:16:00.123456'], ['identity_revision' => 0], ['grant_epoch' => 0]] as $changes) {
            $this->rejected(fn () => DB::table('result_access_grants')->insert(array_replace($row, $changes)), 3819, 'ck_result_access_grants_time');
        }
        foreach (['session_id' => 'fk_result_access_grants_1', 'publication_id' => 'fk_result_access_grants_2', 'student_result_id' => 'fk_result_access_grants_3', 'student_id' => 'fk_result_access_grants_4'] as $field => $fk) {
            $this->rejected(fn () => DB::table('result_access_grants')->insert(array_replace($row, [$field => $field === 'session_id' ? 'missing' : 99999])), 1452, $fk);
        }
        $id = DB::table('result_access_grants')->insertGetId($row);
        $this->rejected(fn () => DB::table('result_access_grants')->insert($row), 1062, 'uq_result_access_grants_1');
        $model = ResultAccessGrant::findOrFail($id);
        $this->assertSame(str_repeat("\x81", 32), $model->token_digest);
        $this->assertArrayNotHasKey('token_digest', $model->toArray());
        $this->assertArrayNotHasKey('session_id', $model->toArray());
        $this->assertJson($model->toJson());
        $this->assertSame('synthetic-guest', $model->session->id);
        $this->assertArrayNotHasKey('payload', $model->session->toArray());
        $this->assertSame($f['publication'], $model->publication->id);
        $this->assertSame($f['studentResult'], $model->studentResult->id);
        $this->assertSame($f['student'], $model->student->id);
        $this->assertSame('123456', $model->expires_at->format('u'));
        DB::table('sessions')->where('id', 'synthetic-guest')->delete();
        $this->assertSame(0, ResultAccessGrant::count());
        $this->assertTrue(DB::table('publications')->where('id', $f['publication'])->exists());
        $user = DB::table('users')->insertGetId(['name' => 'Synthetic Session User', 'username' => 'session.user', 'role' => 'Admin', 'password' => 'synthetic-fixture']);
        DB::table('sessions')->insert($this->sessionRow('staff-session', $user) + ['auth_version' => 1]);
        DB::table('result_access_grants')->insert($this->grantRow($f, 'staff-session'));
        $this->assertSame($user, Session::findOrFail('staff-session')->user->id);
        DB::table('users')->where('id', $user)->delete();
        $this->assertFalse(DB::table('sessions')->where('id', 'staff-session')->exists());
        $this->assertSame(0, ResultAccessGrant::count());
    }
}
