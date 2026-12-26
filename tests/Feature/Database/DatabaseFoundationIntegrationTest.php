<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicDatabaseTestCase;

class DatabaseFoundationIntegrationTest extends AcademicDatabaseTestCase
{
    protected function initializeFoundation(): void
    {
        // This case needs the same guarded owned schema, starting before any migration.
    }

    public function test_fresh_complete_rollback_and_remigration_preserve_the_integrated_schema(): void
    {
        $this->assertSame([], $this->ownedTableNames());
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('+00:00', config('database.connections.mysql.timezone'));
        $this->assertSame('utf8mb4', config('database.connections.mysql.charset'));
        $this->assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS timezone')->timezone);
        $count = count(glob(database_path('migrations/*.php')));
        $this->assertSame(0, Artisan::call('migrate', ['--database' => 'academic_testing', '--force' => true]), Artisan::output());
        $this->assertSame($count, DB::table('migrations')->count());
        $this->assertSame(1, DB::table('migrations')->distinct()->count('batch'));
        $initial = $this->fingerprint();
        $this->assertSame(46, count($this->ownedTableNames()));
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--database' => 'academic_testing', '--step' => $count, '--force' => true]), Artisan::output());
        $this->assertSame(['migrations'], $this->ownedTableNames());
        $this->assertSame(0, DB::table('migrations')->count());
        $database = DB::connection()->getDatabaseName();
        $this->assertSame(0, DB::table('information_schema.triggers')->where('TRIGGER_SCHEMA', $database)->count());
        $this->assertSame(0, Artisan::call('migrate', ['--database' => 'academic_testing', '--force' => true]), Artisan::output());
        $this->assertSame($count, DB::table('migrations')->count());
        $this->assertSame($initial, $this->fingerprint(), 'The full migration cycle must restore the same structure, not only table names.');
    }

    private function ownedTableNames(): array
    {
        return DB::table('information_schema.tables')->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_TYPE', 'BASE TABLE')->orderBy('TABLE_NAME')->pluck('TABLE_NAME')->all();
    }

    private function fingerprint(): array
    {
        // Ignore only ledger row IDs; academic types/defaults/keys/guards must round-trip.
        $snapshot = [
            'columns' => DB::select("SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,COLLATION_NAME,EXTRA,GENERATION_EXPRESSION FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME<>'migrations' ORDER BY TABLE_NAME,ORDINAL_POSITION"),
            'indexes' => DB::select("SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART FROM information_schema.statistics WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME<>'migrations' ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX"),
            'foreign_keys' => DB::select('SELECT CONSTRAINT_NAME,TABLE_NAME,REFERENCED_TABLE_NAME,UPDATE_RULE,DELETE_RULE FROM information_schema.referential_constraints WHERE CONSTRAINT_SCHEMA=DATABASE() ORDER BY CONSTRAINT_NAME'),
            'checks' => DB::select('SELECT CONSTRAINT_NAME,CHECK_CLAUSE FROM information_schema.check_constraints WHERE CONSTRAINT_SCHEMA=DATABASE() ORDER BY CONSTRAINT_NAME'),
            'triggers' => DB::select('SELECT TRIGGER_NAME,EVENT_MANIPULATION,EVENT_OBJECT_TABLE,ACTION_TIMING,ACTION_STATEMENT FROM information_schema.triggers WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME'),
        ];

        return array_map(static fn (array $rows): array => array_map(static fn (object $row): array => (array) $row, $rows), $snapshot);
    }
}
