<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExaminationResultSystemSchemaTest extends TestCase
{
    public function test_local_examination_schema_has_the_result_system_migration(): void
    {
        if (getenv('NATIJA_VERIFY_LOCAL_SCHEMA') !== '1') {
            $this->markTestSkipped('Opt in to the read-only local schema check.');
        }

        $connection = DB::connection();
        $this->assertSame('mysql', $connection->getDriverName());
        $this->assertContains($connection->getConfig('host'), ['127.0.0.1', 'localhost', '::1']);
        $this->assertSame('natija', $connection->getDatabaseName());

        $columns = collect($connection->getSchemaBuilder()->getColumns('examinations'))->keyBy('name');
        $this->assertTrue($columns->has('result_system'), 'Run the result-system migration.');
        $this->assertSame('GPA', trim((string) $columns['result_system']['default'], "'\""));
        $this->assertFalse($columns['result_system']['nullable']);
        $this->assertTrue($connection->table('migrations')
            ->where('migration', '2027_01_01_100000_add_examination_result_system')->exists());
        $this->assertFalse($connection->table('examinations')
            ->whereNotIn('result_system', ['GPA', 'Percentage', 'Legacy'])->exists());
    }
}
