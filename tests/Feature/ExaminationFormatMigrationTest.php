<?php

namespace Tests\Feature;

use App\Services\Results\ResultSystem;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExaminationDatabaseTestCase;

class ExaminationFormatMigrationTest extends ExaminationDatabaseTestCase
{
    public function test_upgrade_keeps_old_records_and_sealed_shapes_and_defaults_future_exams_to_gpa(): void
    {
        $connection = DB::connection('academic_testing');
        $migration = require database_path('migrations/2027_01_01_100000_add_examination_result_system.php');
        $this->assertSame('academic_testing', DB::getDefaultConnection());
        $migration->down();
        $session = $this->academicSession();
        $id = $connection->table('examinations')->insertGetId($this->examRow($session));
        $original = $connection->table('examinations')->find($id);
        $migration->up();
        $legacy = (array) $connection->table('examinations')->find($id);
        $this->assertSame('Legacy', $legacy['result_system']);
        unset($legacy['result_system']);
        $this->assertEquals((array) $original, $legacy);
        $evidence = ['exam' => 'Terminal', 'identity' => ['symbol' => 'Synthetic']];
        $this->assertSame('Legacy', ResultSystem::format($evidence));
        $this->assertSame($evidence, ResultSystem::seal($evidence, 'Legacy'));
        $new = $connection->table('examinations')->insertGetId($this->examRow($session, 'EXM000002', 'Second Terminal'));
        $this->assertSame('GPA', $connection->table('examinations')->where('id', $new)->value('result_system'));
        $tables = $connection->getSchemaBuilder()->getTableListing($connection->getDatabaseName(), false);
        $this->assertCount(19, $tables);
        $this->assertCount(15, array_diff($tables, ['migrations', 'cache', 'cache_locks', 'sessions']));
    }
}
