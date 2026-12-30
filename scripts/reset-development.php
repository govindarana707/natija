<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Explicitly destructive development reset; never an application endpoint or production migration.
if (! in_array('--execute', $argv, true)) {
    echo "DS09 development reset requires --execute and --verified-schema=natija_ds09_<timestamp>. No changes made.\n";
    exit(0);
}

try {
    require dirname(__DIR__).'/vendor/autoload.php';
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $db = DB::connection();
    if (! $app->environment('local') || config('database.default') !== 'mysql' || $db->getDriverName() !== 'mysql' || $db->getDatabaseName() !== 'natija'
        || ! in_array($db->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
        || $db->selectOne('SELECT DATABASE() AS name')->name !== 'natija' || ! $app->isDownForMaintenance()) {
        throw new RuntimeException('Only the maintained local MySQL natija database may be reset.');
    }
    $verified = null;
    foreach ($argv as $argument) {
        if (str_starts_with($argument, '--verified-schema=')) {
            $verified = substr($argument, 18);
        }
    }
    if (! is_string($verified) || ! preg_match('/\Anatija_ds09_[0-9]{8}_[0-9]{6}\z/D', $verified)) {
        throw new RuntimeException('A named isolated DS09 schema is required.');
    }
    $reportPath = getenv('LOCALAPPDATA').'/NATIJA/DS09/isolated-schema.json';
    $report = is_file($reportPath) ? json_decode(file_get_contents($reportPath), true, 512, JSON_THROW_ON_ERROR) : [];
    if (($report['database'] ?? null) !== $verified || ($report['schema_sha256'] ?? null) !== hash_file('sha256', dirname(__DIR__).'/database/schema/ds09.php') || empty($report['fk_checks'])) {
        throw new RuntimeException('Current schema code must match the accepted isolated verification report.');
    }
    $definition = require dirname(__DIR__).'/database/schema/ds09.php';
    $expected = [...array_keys($definition['tables']), 'migrations'];
    $actual = array_map(fn ($row) => $row->TABLE_NAME, $db->select('SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA=? AND TABLE_TYPE=?', [$verified, 'BASE TABLE']));
    sort($expected);
    sort($actual);
    if ($actual !== $expected || count($actual) !== 19) {
        throw new RuntimeException('Isolated DS09 inventory has not been verified.');
    }
    // Compare the real column/constraint/trigger definitions, never operational record histories.
    $metadata = ['columns' => ['TABLE_SCHEMA', 'TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,GENERATION_EXPRESSION,COLLATION_NAME'], 'table_constraints' => ['CONSTRAINT_SCHEMA', 'TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE,ENFORCED'], 'triggers' => ['TRIGGER_SCHEMA', 'TRIGGER_NAME,ACTION_STATEMENT'], 'referential_constraints' => ['CONSTRAINT_SCHEMA', 'TABLE_NAME,CONSTRAINT_NAME,REFERENCED_TABLE_NAME,UPDATE_RULE,DELETE_RULE']];
    $verifyMetadata = function (string $database) use ($metadata, $report): void {
        foreach ($metadata as $view => [$schemaColumn, $fields]) {
            $rows = DB::connection('mysql')->select("SELECT $fields FROM information_schema.$view WHERE $schemaColumn=? ORDER BY 1,2", [$database]);
            if (hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR)) !== ($report['metadata_hashes'][$view] ?? null)) {
                throw new RuntimeException('Schema metadata differs from the accepted isolated installation.');
            }
        }
    };
    $verifyMetadata($verified);
    $backupRoot = getenv('LOCALAPPDATA').'/NATIJA/DS02/20261229T051653Z';
    foreach (['database.sql.dpapi', 'application.tar.dpapi', 'credential-delivery.tar.dpapi', 'provenance.tar.dpapi'] as $name) {
        if (! is_file($backupRoot.'/'.$name)) {
            throw new RuntimeException('Existing DS02 recovery artifacts must remain available.');
        }
    }
    // Retain only school configuration and a usable Admin login. Academic/staff test records are disposable.
    $school = (array) $db->table('school_profile')->where('id', 1)->first();
    $admin = (array) $db->table('users')->where('role', 'Admin')->where('status', 'Active')->orderBy('id')->first();
    if (! $school || empty($admin['password'])) {
        throw new RuntimeException('A school configuration and Active Admin login are required.');
    }
    $login = array_intersect_key($admin, array_flip(['id', 'auth_version', 'name', 'username', 'email', 'password', 'must_change_password', 'temporary_password_expires_at', 'password_changed_at', 'email_verified_at']));
    $login += ['role' => 'Admin', 'status' => 'Active', 'remember_token' => null];
    unset($school['id'], $school['created_at'], $school['updated_at']);
    $retired = ['jobs', 'failed_jobs', 'job_batches', 'password_reset_tokens', 'marks_imports', 'result_access_grants', 'identifier_sequences'];
    $source = $db->getSchemaBuilder()->getTableListing($db->getDatabaseName(), false);
    $previous = [...$expected, ...$retired];
    sort($source);
    sort($previous);
    if ($source !== $previous || $db->table('users')->count() !== 1 || $db->table('school_profile')->count() !== 1) {
        throw new RuntimeException('Expected a DS08 development baseline with one Admin.');
    }
    foreach (array_diff($source, ['users', 'school_profile', 'migrations', 'audit_events', 'sessions', 'cache', 'cache_locks']) as $table) {
        if ($db->table($table)->exists()) {
            throw new RuntimeException('Development reset refused: non-empty source dependencies.');
        }
    }
    if (config('queue.default') !== 'sync' || config('queue.failed.driver') !== 'null'
        || config('session.driver') !== 'database' || config('cache.default') !== 'database'
        || config('session.table') !== 'sessions' || config('session.connection') !== null
        || ! config('session.block') || ! config('session.encrypt')) {
        throw new RuntimeException('DS09 requires sync work and protected, locked database sessions.');
    }
    $pdo = $db->getPdo();
    $pdo->exec('DROP DATABASE `natija`');
    $pdo->exec('CREATE DATABASE `natija` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    DB::purge($db->getName());
    $code = Artisan::call('migrate', ['--database' => 'mysql', '--force' => true]);
    if ($code !== 0) {
        throw new RuntimeException('Clean baseline installation failed; keep maintenance active.');
    }
    DB::transaction(function () use ($school, $login) {
        DB::table('school_profile')->insert(['id' => 1] + $school);
        DB::table('users')->insert($login);
        DB::table('audit_events')->insert(['actor_kind' => 'System', 'action' => 'schema.ds09_development_reset', 'entity_type' => 'Schema', 'correlation_id' => (string) Str::uuid(), 'reason' => 'Owner-authorized disposable development data reset after isolated DS09 verification.']);
    });
    foreach (['school_profile' => $school, 'users' => $login] as $table => $retained) {
        $saved = (array) DB::table($table)->sole();
        foreach ($retained as $field => $value) {
            if ($saved[$field] !== $value) {
                throw new RuntimeException('Retained school configuration or Admin login verification failed; keep maintenance active.');
            }
        }
    }
    $tables = DB::getSchemaBuilder()->getTableListing('natija', false);
    if (count($tables) !== 19 || array_diff($tables, $expected)) {
        throw new RuntimeException('Final inventory failed; keep maintenance active.');
    }
    $verifyMetadata('natija');
    echo "DS09 local reset complete: 15 business / 19 physical tables. School configuration and Admin login retained; academic and Teacher test records reset. DS02 and other databases untouched.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'STOP: '.($error instanceof RuntimeException ? $error->getMessage() : 'Development reset failed; retain maintenance and inspect the local error privately.').PHP_EOL);
    exit(1);
}
