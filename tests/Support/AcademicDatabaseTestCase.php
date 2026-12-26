<?php

namespace Tests\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

abstract class AcademicDatabaseTestCase extends TestCase
{
    private ?PDO $server = null;

    private ?string $ownedDatabase = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('NATIJA_MYSQL_TESTS') !== '1') {
            $this->markTestSkipped('Opt in with NATIJA_MYSQL_TESTS=1; only disposable loopback MySQL schemas are used.');
        }
        $host = getenv('NATIJA_TEST_MYSQL_HOST') ?: '127.0.0.1';
        if (! $this->app->environment('testing') || ! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            $this->fail('Database tests require testing environment and loopback MySQL.');
        }
        $port = getenv('NATIJA_TEST_MYSQL_PORT') ?: '3306';
        if (! ctype_digit($port)) {
            $this->fail('Invalid test database port.');
        }
        $username = getenv('NATIJA_TEST_MYSQL_USERNAME') ?: 'root';
        $password = getenv('NATIJA_TEST_MYSQL_PASSWORD') ?: '';
        $this->server = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $username, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $version = $this->server->query('SELECT VERSION()')->fetchColumn();
        $this->assertStringNotContainsString('MariaDB', $version);
        $this->assertTrue(version_compare($version, '8.4.3', '>='));
        // CREATE without IF NOT EXISTS guarantees ownership; never reuse an existing schema.
        $database = 'natija_academic_test_'.bin2hex(random_bytes(8));
        $this->server->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $this->ownedDatabase = $database;
        config(['database.connections.academic_testing' => [
            'driver' => 'mysql', 'url' => null, 'host' => $host, 'port' => $port,
            'database' => $database, 'username' => $username, 'password' => $password,
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '',
            'strict' => true, 'engine' => 'InnoDB', 'timezone' => '+00:00',
        ]]);
        DB::setDefaultConnection('academic_testing');
        $this->initializeFoundation();
    }

    protected function initializeFoundation(): void
    {
        foreach (glob(database_path('migrations/0001_*.php')) as $path) {
            $migration = require $path;
            $migration->up();
        }
        $this->migrateFile('2026_12_22_000100_create_identity_and_academic_foundation.php');
    }

    protected function tearDown(): void
    {
        try {
            DB::purge('academic_testing');
            if ($this->server !== null && $this->ownedDatabase !== null && preg_match('/^natija_academic_test_[a-f0-9]{16}$/D', $this->ownedDatabase)) {
                $this->server->exec("DROP DATABASE `{$this->ownedDatabase}`");
                $this->ownedDatabase = null;
            }
        } finally {
            $this->server = null;
            parent::tearDown();
        }
    }

    protected function migrateFile(string $file): void
    {
        $this->assertSame(0, Artisan::call('migrate', [
            '--database' => 'academic_testing', '--path' => 'database/migrations/'.$file, '--force' => true,
        ]), Artisan::output());
    }

    protected function rollbackFile(string $file): void
    {
        $this->assertSame(0, Artisan::call('migrate:rollback', [
            '--database' => 'academic_testing', '--path' => 'database/migrations/'.$file, '--step' => 1, '--force' => true,
        ]), Artisan::output());
    }

    protected function rejected(callable $operation, int $code, string $constraint): void
    {
        try {
            $operation();
            $this->fail("Expected {$constraint} rejection.");
        } catch (QueryException $error) {
            $this->assertSame($code, $error->errorInfo[1]);
            $this->assertStringContainsString($constraint, $error->getMessage());
        }
    }

    protected function academicSession(string $label = '2083'): int
    {
        return DB::table('academic_sessions')->insertGetId(['label' => $label, 'starts_on' => '2026-04-14', 'ends_on' => '2027-04-13']);
    }

    protected function scope(int $session, string $name = 'Class 9', string $mode = 'Sectionless'): array
    {
        $class = DB::table('classes')->insertGetId(['name' => $name, 'name_normalized' => strtolower($name)]);
        $offering = DB::table('class_offerings')->insertGetId(['session_id' => $session, 'class_id' => $class, 'section_mode' => $mode]);
        $cohort = DB::table('cohorts')->insertGetId(['class_offering_id' => $offering]);

        return [$offering, $cohort, $class];
    }

    protected function actor(): int
    {
        return DB::table('users')->insertGetId(['name' => 'Synthetic Admin', 'username' => 'test.admin', 'password' => 'synthetic-not-a-credential', 'role' => 'Admin']);
    }

    protected function student(string $code = 'ST000001'): int
    {
        return DB::table('students')->insertGetId(['student_code' => $code, 'full_name' => 'Synthetic Student', 'dob' => '2010-01-01', 'gender' => 'Test label', 'admission_date' => '2025-01-01', 'guardian_name' => 'Synthetic Guardian', 'guardian_contact' => '0000000000', 'address' => 'Test Address']);
    }

    protected function subjectOffering(int $offering, string $code = 'MATH-9', string $kind = 'Optional'): int
    {
        $subject = DB::table('subjects')->insertGetId(['code' => $code, 'name' => 'Synthetic Subject']);

        return DB::table('subject_offerings')->insertGetId(['class_offering_id' => $offering, 'subject_id' => $subject, 'requirement_kind' => $kind, 'credit_hours' => '4.00']);
    }

    protected function rollRow(int $cohort, int $student, int $actor, string $number = '1'): array
    {
        return ['cohort_id' => $cohort, 'student_id' => $student, 'roll_number' => $number, 'allocation_mode' => 'Manual', 'allocated_by' => $actor, 'allocated_at' => '2026-04-15 01:00:00.123456'];
    }

    protected function enrollmentRow(int $session, int $offering, int $cohort, int $student, int $actor): array
    {
        return ['student_id' => $student, 'session_id' => $session, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'starts_on' => '2026-04-15', 'change_reason' => 'Synthetic confirmed entry', 'confirmed_by' => $actor, 'confirmed_at' => '2026-04-15 01:00:00.123456'];
    }
}
