<?php

namespace Tests\Feature\Database;

use App\Models\GradingPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\AcademicDatabaseTestCase;

class GradingPolicyFoundationTest extends AcademicDatabaseTestCase
{
    private const MIGRATION = '2026_12_22_000450_create_grading_policies.php';

    public function test_migration_rollback_reapplication_defaults_casts_and_populated_guard(): void
    {
        $this->migrateFile(self::MIGRATION);
        $this->rollbackFile(self::MIGRATION);
        $this->assertFalse(Schema::hasTable('grading_policies'));
        $this->assertTrue(Schema::hasColumn('users', 'username'));
        $this->migrateFile(self::MIGRATION);
        $policy = GradingPolicy::forceCreate(['name' => 'Synthetic policy', 'version' => 1, 'policy_contract' => ['synthetic_fixture' => true]]);
        $policy->refresh();
        $this->assertSame(1, $policy->version);
        $this->assertSame('Draft', $policy->status);
        $this->assertSame('HALF_UP', $policy->rounding_mode);
        $this->assertSame(2, $policy->display_places);
        $this->assertSame(['synthetic_fixture' => true], $policy->policy_contract);
        $this->assertInstanceOf(CarbonImmutable::class, $policy->created_at);
        $this->assertNull($policy->approvedBy);
        $migration = require database_path('migrations/'.self::MIGRATION);
        try {
            $migration->down();
            $this->fail('Populated policy rollback must be refused.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Rollback refused', $error->getMessage());
        }
        $this->assertSame(1, GradingPolicy::count());
        $this->assertFalse(Schema::hasTable('grading_bands'));
    }

    public function test_unique_revision_checks_json_and_approval_foreign_key(): void
    {
        $this->migrateFile(self::MIGRATION);
        $actor = $this->actor();
        $row = ['name' => 'Synthetic policy', 'version' => 1, 'policy_contract' => '{"synthetic_fixture":true}', 'approved_by' => $actor, 'approved_at' => '2026-12-22 01:00:00.123456'];
        $id = DB::table('grading_policies')->insertGetId($row);
        $this->rejected(fn () => DB::table('grading_policies')->insert($row), 1062, 'uq_grading_policies_1');
        DB::table('grading_policies')->insert(array_replace($row, ['version' => 2]));
        foreach ([['version' => 0], ['rounding_mode' => 'DOWN'], ['display_places' => 3]] as $changes) {
            $this->rejected(fn () => DB::table('grading_policies')->where('id', $id)->update($changes), 3819, 'ck_grading_policies_contract');
        }
        $this->rejected(fn () => DB::table('grading_policies')->where('id', $id)->update(['status' => 'Unknown']), 3819, 'ck_grading_policies_status');
        $this->rejected(fn () => DB::table('grading_policies')->where('id', $id)->update(['approved_by' => 99999]), 1452, 'fk_grading_policies_1');
        $this->rejected(fn () => DB::table('grading_policies')->where('id', $id)->update(['policy_contract' => 'invalid json']), 3140, 'Invalid JSON');
        $this->rejected(fn () => DB::table('users')->where('id', $actor)->delete(), 1451, 'fk_grading_policies_1');
        $model = GradingPolicy::findOrFail($id);
        $this->assertSame($actor, $model->approvedBy->id);
        $this->assertSame('123456', $model->approved_at->format('u'));
    }
}
