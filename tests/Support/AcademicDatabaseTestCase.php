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
        $this->assertSame(0, Artisan::call('migrate', ['--database' => 'academic_testing', '--force' => true]), Artisan::output());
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

    protected function populatedRollbackRefused(): void
    {
        $this->assertSame('academic_testing', DB::getDefaultConnection());
        $this->assertSame($this->ownedDatabase, DB::connection()->getDatabaseName());
        $baseline = require glob(database_path('migrations/*ds09*'))[0];
        try {
            $baseline->down();
            $this->fail('Populated rollback must stop before DDL.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Populated academic schema', $e->getMessage());
        }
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
        $class = DB::table('classes')->insertGetId(['session_id' => $session, 'name' => $name, 'name_normalized' => strtolower($name), 'section_mode' => $mode]);

        return [$class, $mode === 'Sectionless' ? '' : 'A', $class];
    }

    protected function actor(): int
    {
        return DB::table('users')->insertGetId(['name' => 'Synthetic Admin', 'username' => 'test.admin', 'password' => 'synthetic-not-a-credential', 'role' => 'Admin']);
    }

    protected function student(string $code = 'ST000001'): int
    {
        return DB::table('students')->insertGetId(['student_code' => $code, 'full_name' => 'Synthetic Student', 'dob' => '2010-01-01', 'gender' => 'Test label', 'admission_date' => '2025-01-01', 'guardian_name' => 'Synthetic Guardian', 'guardian_contact' => '0000000000', 'address' => 'Test Address']);
    }

    protected function subject(int $class, string $code = 'MATH-9', string $kind = 'Compulsory'): int
    {
        return DB::table('subjects')->insertGetId(['code' => $code, 'name' => 'Synthetic Subject']);
    }

    protected function enrollmentRow(int $session, int $offering, string $cohort, int $student, int $actor): array
    {
        // Synthetic fixtures only: explicit rows bypass the application allocator.
        $scope = fn () => DB::table('enrollments')->where('class_id', $offering)->where('section_label', $cohort);
        $anchor = $scope()->whereNotNull('roll_next_number')->first();
        $number = $anchor ? (int) $anchor->roll_next_number : 1;
        if ($anchor) {
            DB::table('enrollments')->where('id', $anchor->id)->update(['roll_next_number' => $number + 1]);
        }

        return ['roll_number' => (string) $number, 'allocation_mode' => 'Manual', 'allocated_by' => $actor, 'allocated_at' => '2026-04-15 01:00:00.123456', 'roll_next_number' => $anchor ? null : $number + 1, 'student_id' => $student, 'session_id' => $session, 'class_id' => $offering, 'section_label' => $cohort, 'starts_on' => '2026-04-15', 'change_reason' => 'Synthetic confirmed entry', 'confirmed_by' => $actor, 'confirmed_at' => '2026-04-15 01:00:00.123456'];
    }
}
