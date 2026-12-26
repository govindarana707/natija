<?php

namespace Tests\Feature\Database;

use App\Models\MarksImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SecurityDatabaseTestCase;

class MarksImportsFoundationTest extends SecurityDatabaseTestCase
{
    protected const IMPORTS = '2026_12_22_001500_create_marks_imports.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFile(self::ACCESS);
        $this->migrateFile(self::IMPORTS);
    }

    public function test_empty_rollback_reapplication_import_metadata_constraints_and_references(): void
    {
        $this->rollbackFile(self::IMPORTS);
        $this->assertFalse(Schema::hasTable('marks_imports'));
        $this->migrateFile(self::IMPORTS);
        $f = $this->securityFixture();
        $row = $this->importRow($f);
        foreach ([
            [['size_bytes' => 0], 'ck_marks_imports_limits'],
            [['size_bytes' => 5000001], 'ck_marks_imports_limits'],
            [['row_count' => 1001], 'ck_marks_imports_limits'],
            [['status' => 'Unknown'], 'ck_marks_imports_status'],
            [['status' => 'Applied'], 'ck_marks_imports_applied'],
            [['status' => 'Cancelled'], 'ck_marks_imports_cancelled'],
            [['cancelled_by' => $f['actor']], 'ck_marks_imports_cancel_actor_pair'],
            [['expected_draft_revision' => 0], 'ck_marks_imports_versions'],
            [['expected_configuration_revision' => 0], 'ck_marks_imports_versions'],
            [['expected_roster_revision' => 0], 'ck_marks_imports_versions'],
            [['delete_after' => '2026-07-18 03:00:00.123457'], 'ck_marks_imports_cleanup'],
            [['delete_after' => '2026-07-17 02:00:00'], 'ck_marks_imports_cleanup'],
        ] as [$changes, $check]) {
            $this->rejected(fn () => DB::table('marks_imports')->insert(array_replace($row, $changes)), 3819, $check);
        }
        $this->rejected(fn () => DB::table('marks_imports')->insert(array_replace($row, ['batch_id' => 99999])), 1452, 'fk_marks_imports_1');
        $this->rejected(fn () => DB::table('marks_imports')->insert(array_replace($row, ['requested_by' => 99999])), 1452, 'fk_marks_imports_2');
        $this->rejected(fn () => DB::table('marks_imports')->insert(array_replace($row, ['status' => 'Cancelled', 'cancelled_by' => 99999, 'cancelled_at' => '2026-07-17 03:01:00'])), 1452, 'fk_marks_imports_3');
        $id = DB::table('marks_imports')->insertGetId($row);
        $this->rejected(fn () => DB::table('marks_imports')->insert($row), 1062, 'uq_marks_imports_1');
        $model = MarksImport::findOrFail($id);
        $this->assertSame(str_repeat("\x82", 32), $model->file_checksum);
        $this->assertArrayNotHasKey('file_checksum', $model->toArray());
        $this->assertArrayNotHasKey('private_path', $model->toArray());
        $this->assertArrayNotHasKey('validation_report_path', $model->toArray());
        $this->assertJson($model->toJson());
        $this->assertSame(['synthetic_fixture' => true], $model->metadata_snapshot);
        $this->assertSame($f['batch'], $model->batch->id);
        $this->assertSame($f['actor'], $model->requestedBy->id);
        $this->assertSame($id, $model->batch->imports->sole()->id);
    }

    public function test_cancellation_terminal_states_cleanup_metadata_and_preserved_marks(): void
    {
        $f = $this->securityFixture();
        $row = $this->importRow($f);
        $id = DB::table('marks_imports')->insertGetId($row);
        DB::table('marks_imports')->where('id', $id)->update(['status' => 'Validated', 'outcome' => '{"valid_rows":1}']);
        DB::table('marks_imports')->where('id', $id)->update(['status' => 'Cancelled', 'cancelled_by' => $f['actor'], 'cancelled_at' => '2026-07-17 03:01:00', 'cancel_reason' => 'Synthetic cancellation']);
        $this->rejected(fn () => DB::table('marks_imports')->where('id', $id)->update(['status' => 'Validated', 'cancelled_by' => null, 'cancelled_at' => null]), 1644, 'Cancelled and Applied imports are terminal');
        $this->rejected(fn () => DB::table('marks_imports')->where('id', $id)->update(['expected_draft_revision' => 2]), 1644, 'Import source identity and revision metadata are immutable');
        $this->rejected(fn () => DB::table('marks_imports')->where('id', $id)->update(['cancel_reason' => 'Changed']), 1644, 'Import cancellation history is immutable');
        DB::table('marks_imports')->where('id', $id)->update(['private_path' => null, 'validation_report_path' => null, 'cleaned_at' => '2026-07-17 04:00:00']);
        $model = MarksImport::findOrFail($id);
        $this->assertSame($f['actor'], $model->cancelledBy->id);
        $this->assertSame('Cancelled', $model->status);
        $this->assertSame(['valid_rows' => 1], $model->outcome);
        $this->assertNotNull($model->cleaned_at);
        $this->assertNull($model->private_path);
        $applied = DB::table('marks_imports')->insertGetId(array_replace($row, ['request_key' => '00000000-0000-4000-8000-000000000002', 'status' => 'Applied', 'applied_at' => '2026-07-17 03:02:00']));
        $this->rejected(fn () => DB::table('marks_imports')->where('id', $applied)->update(['status' => 'Cancelled', 'applied_at' => null, 'cancelled_by' => $f['actor'], 'cancelled_at' => '2026-07-17 03:03:00']), 1644, 'Cancelled and Applied imports are terminal');
        $rejected = DB::table('marks_imports')->insertGetId(array_replace($row, ['request_key' => '00000000-0000-4000-8000-000000000003', 'status' => 'Rejected']));
        $this->rejected(fn () => DB::table('marks_imports')->where('id', $rejected)->update(['status' => 'Cancelled', 'cancelled_by' => $f['actor'], 'cancelled_at' => '2026-07-17 03:03:00']), 1644, 'Only unapplied Uploaded or Validated imports may be cancelled');
        DB::table('marks_imports')->insert(array_replace($row, ['request_key' => '00000000-0000-4000-8000-000000000004', 'status' => 'Expired']));
        $this->assertSame('10.00', DB::table('marks_entries')->where('id', $f['entry'])->value('theory_mark'));
        $migration = require database_path('migrations/'.self::IMPORTS);
        try {
            $migration->down();
            $this->fail('Populated import rollback must fail.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Rollback refused', $e->getMessage());
        }
        $this->assertSame(4, MarksImport::count());
    }
}
