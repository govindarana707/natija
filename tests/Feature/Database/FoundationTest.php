<?php

namespace Tests\Feature\Database;

use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    private const MIGRATION = 'database/migrations/2026_12_22_000100_create_identity_and_academic_foundation.php';

    private const TABLES = ['school_profile', 'users', 'teachers', 'students', 'academic_sessions', 'classes', 'sections'];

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
        $database = 'natija_foundation_test_'.bin2hex(random_bytes(8));
        $this->server->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $this->ownedDatabase = $database;
        config(['database.connections.foundation_testing' => [
            'driver' => 'mysql', 'url' => null, 'host' => $host, 'port' => $port,
            'database' => $database, 'username' => $username, 'password' => $password,
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '',
            'strict' => true, 'engine' => 'InnoDB', 'timezone' => '+00:00',
        ]]);
        DB::setDefaultConnection('foundation_testing');
        foreach (glob(database_path('migrations/0001_*.php')) as $path) {
            $migration = require $path;
            $migration->up();
        }
    }

    protected function tearDown(): void
    {
        try {
            DB::purge('foundation_testing');
            if ($this->server !== null && $this->ownedDatabase !== null && preg_match('/^natija_foundation_test_[a-f0-9]{16}$/D', $this->ownedDatabase)) {
                $this->server->exec("DROP DATABASE `{$this->ownedDatabase}`");
                $this->ownedDatabase = null;
            }
        } finally {
            $this->server = null;
            parent::tearDown();
        }
    }

    private function migrateFoundation(): void
    {
        $this->assertSame(0, Artisan::call('migrate', [
            '--database' => 'foundation_testing', '--path' => self::MIGRATION, '--force' => true,
        ]), Artisan::output());
    }

    private function rollbackFoundation(): void
    {
        $this->assertSame(0, Artisan::call('migrate:rollback', [
            '--database' => 'foundation_testing', '--path' => self::MIGRATION, '--step' => 1, '--force' => true,
        ]), Artisan::output());
    }

    public function test_migration_rollback_and_reapplication_preserve_framework_infrastructure(): void
    {
        DB::table('cache')->insert(['key' => 'preserved', 'value' => 'synthetic', 'expiration' => 123]);
        $this->migrateFoundation();
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
        $this->rollbackFoundation();
        $this->assertFalse(Schema::hasColumn('users', 'username'));
        $email = DB::selectOne("SELECT DATA_TYPE AS type, CHARACTER_MAXIMUM_LENGTH AS size, IS_NULLABLE AS nullable FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='email'");
        $this->assertSame('varchar', $email->type);
        $this->assertSame(255, $email->size);
        $this->assertSame('NO', $email->nullable);
        foreach (['password_reset_tokens', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
        $this->assertSame('synthetic', DB::table('cache')->value('value'));
        $this->migrateFoundation();
    }

    public function test_existing_accounts_block_migration_before_any_ddl(): void
    {
        DB::table('users')->insert(['name' => 'Synthetic Legacy', 'email' => 'legacy@example.test', 'password' => 'not-a-real-password']);
        $migration = require base_path(self::MIGRATION);
        try {
            $migration->up();
            $this->fail('Populated users must not be silently backfilled.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('backfill', $error->getMessage());
        }
        $this->assertFalse(Schema::hasTable('school_profile'));
        $this->assertFalse(Schema::hasColumn('users', 'username'));
        $this->assertSame('legacy@example.test', DB::table('users')->value('email'));
    }

    public function test_populated_rollback_is_refused_without_losing_data(): void
    {
        $this->migrateFoundation();
        DB::table('sections')->insert(['name' => 'A', 'name_normalized' => 'a']);
        $migration = require base_path(self::MIGRATION);
        try {
            $migration->down();
            $this->fail('Populated rollback must be refused.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Rollback refused', $error->getMessage());
        }
        $this->assertSame('A', DB::table('sections')->value('name'));
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
    }

    public function test_schema_has_enforced_checks_indexes_binary_keys_microseconds_and_utc(): void
    {
        $this->migrateFoundation();
        $this->assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS timezone')->timezone);
        foreach (self::TABLES as $table) {
            $meta = DB::selectOne('SELECT ENGINE AS engine, TABLE_COLLATION AS collation FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
            $this->assertSame('InnoDB', $meta->engine);
            $this->assertStringStartsWith('utf8mb4_', $meta->collation);
            foreach (['created_at', 'updated_at'] as $column) {
                $time = DB::selectOne('SELECT DATA_TYPE AS type, DATETIME_PRECISION AS precision_value, IS_NULLABLE AS nullable FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$table, $column]);
                $this->assertSame('datetime', $time->type);
                $this->assertSame(6, $time->precision_value);
                $this->assertSame('NO', $time->nullable);
            }
        }
        $this->assertSame(19, DB::table('information_schema.table_constraints')->where('CONSTRAINT_SCHEMA', $this->ownedDatabase)->where('CONSTRAINT_TYPE', 'CHECK')->where('ENFORCED', 'YES')->count());
        $this->assertSame(9, DB::table('information_schema.table_constraints')->where('CONSTRAINT_SCHEMA', $this->ownedDatabase)->where('CONSTRAINT_NAME', 'like', 'uq_%')->count());
        foreach (['users' => ['username', 'email'], 'teachers' => ['teacher_code'], 'students' => ['student_code'], 'academic_sessions' => ['label'], 'classes' => ['name_normalized'], 'sections' => ['name_normalized']] as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertSame('utf8mb4_bin', DB::selectOne('SELECT COLLATION_NAME AS collation FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$table, $column])->collation);
            }
        }
        $guard = DB::selectOne("SELECT EXTRA AS extra FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='academic_sessions' AND COLUMN_NAME='active_guard'");
        $this->assertSame('STORED GENERATED', $guard->extra);
        $fk = DB::selectOne("SELECT DELETE_RULE AS deletion, UPDATE_RULE AS updating FROM information_schema.referential_constraints WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME='fk_teachers_1'");
        $this->assertSame('RESTRICT', $fk->deletion);
        $this->assertSame('RESTRICT', $fk->updating);
        $this->assertFalse(Schema::hasColumn('students', 'user_id'));
        $this->assertFalse(Schema::hasColumn('sections', 'class_id'));
    }

    public static function invalidRows(): array
    {
        return [
            'singleton' => ['school_profile', ['id' => 2], 'ck_school_profile_singleton'],
            'school revision' => ['school_profile', ['profile_revision' => 0], 'ck_school_profile_revision'],
            'short username' => ['users', ['username' => 'ab'], 'ck_users_username_format'],
            'username namespace' => ['users', ['username' => 'a@b'], 'ck_users_username_format'],
            'username whitespace' => ['users', ['username' => 'ab c'], 'ck_users_username_format'],
            'username uppercase' => ['users', ['username' => 'Admin'], 'ck_users_username_format'],
            'username unicode' => ['users', ['username' => "\u{00E9}cole"], 'ck_users_username_format'],
            'email namespace' => ['users', ['email' => 'invalid'], 'ck_users_email_namespace'],
            'email uppercase' => ['users', ['email' => 'Staff@example.test'], 'ck_users_email_namespace'],
            'email padding' => ['users', ['email' => ' staff@example.test'], 'ck_users_email_namespace'],
            'role' => ['users', ['role' => 'Student'], 'ck_users_role'],
            'account status' => ['users', ['status' => 'Pending'], 'ck_users_status'],
            'password boolean' => ['users', ['must_change_password' => 2], 'ck_users_must_change_password'],
            'auth revision' => ['users', ['auth_version' => 0], 'ck_users_auth_version'],
            'teacher zero' => ['teachers', ['teacher_code' => 'TCH0000'], 'ck_teachers_code'],
            'teacher format' => ['teachers', ['teacher_code' => 'tch0001'], 'ck_teachers_code'],
            'teacher dates' => ['teachers', ['dob' => '2030-01-01'], 'ck_teachers_dates'],
            'employment' => ['teachers', ['employment_status' => 'Unknown'], 'ck_teachers_employment_status'],
            'student zero' => ['students', ['student_code' => 'ST000000'], 'ck_students_code'],
            'student format' => ['students', ['student_code' => 'st000001'], 'ck_students_code'],
            'student dates' => ['students', ['dob' => '2030-01-01'], 'ck_students_dates'],
            'student status' => ['students', ['status' => 'Graduated'], 'ck_students_status'],
            'identity revision' => ['students', ['identity_revision' => 0], 'ck_students_revision'],
            'session status' => ['academic_sessions', ['status' => 'Unknown'], 'ck_academic_sessions_status'],
            'session dates' => ['academic_sessions', ['ends_on' => '2025-01-01'], 'ck_academic_sessions_dates'],
            'class boolean' => ['classes', ['is_active' => 2], 'ck_classes_is_active'],
            'section boolean' => ['sections', ['is_active' => 2], 'ck_sections_is_active'],
        ];
    }

    public function test_database_rejects_invalid_rows(): void
    {
        $this->migrateFoundation();
        foreach (self::invalidRows() as [$table, $overrides, $constraint]) {
            try {
                DB::table($table)->insert(array_replace($this->row($table), $overrides));
                $this->fail("Expected {$constraint} rejection.");
            } catch (QueryException $error) {
                $this->assertSame(3819, $error->errorInfo[1]);
                $this->assertStringContainsString($constraint, $error->getMessage());
            }
        }
    }

    public static function duplicateKeys(): array
    {
        return [
            ['school_profile', [], 'PRIMARY'],
            ['users', ['email' => null], 'uq_users_1'],
            ['users', ['username' => 'second'], 'uq_users_2'],
            ['teachers', [], 'uq_teachers_2'],
            ['students', [], 'uq_students_1'],
            ['academic_sessions', [], 'uq_academic_sessions_1'],
            ['classes', [], 'uq_classes_1'],
            ['sections', [], 'uq_sections_1'],
        ];
    }

    public function test_database_rejects_duplicate_identity_keys(): void
    {
        $this->migrateFoundation();
        foreach (self::duplicateKeys() as [$table, $second, $constraint]) {
            DB::beginTransaction();
            try {
                DB::table($table)->insert($this->row($table));
                DB::table($table)->insert(array_replace($this->row($table), $second));
                $this->fail("Expected {$constraint} uniqueness rejection.");
            } catch (QueryException $error) {
                $this->assertSame(1062, $error->errorInfo[1]);
                $this->assertStringContainsString($constraint, $error->getMessage());
            } finally {
                DB::rollBack();
            }
        }
    }

    public function test_one_active_session_and_multiple_planned_sessions(): void
    {
        $this->migrateFoundation();
        $first = DB::table('academic_sessions')->insertGetId($this->row('academic_sessions') + ['status' => 'Active']);
        DB::table('academic_sessions')->insert(array_replace($this->row('academic_sessions'), ['label' => '2084']));
        DB::table('academic_sessions')->insert(array_replace($this->row('academic_sessions'), ['label' => '2085']));
        try {
            DB::table('academic_sessions')->where('label', '2084')->update(['status' => 'Active']);
            $this->fail('Two active sessions must be rejected.');
        } catch (QueryException $error) {
            $this->assertSame(1062, $error->errorInfo[1]);
            $this->assertStringContainsString('uq_academic_sessions_2', $error->getMessage());
        }
        DB::transaction(function () use ($first) {
            DB::table('academic_sessions')->where('id', $first)->update(['status' => 'Completed']);
            DB::table('academic_sessions')->where('label', '2084')->update(['status' => 'Active']);
        });
        $this->assertNull(DB::table('academic_sessions')->where('id', $first)->value('active_guard'));
        $this->assertSame(1, DB::table('academic_sessions')->where('label', '2084')->value('active_guard'));
    }

    public function test_teacher_nullable_unique_link_fk_and_restricted_delete_and_update(): void
    {
        $this->migrateFoundation();
        DB::table('teachers')->insert($this->row('teachers'));
        DB::table('teachers')->insert(array_replace($this->row('teachers'), ['teacher_code' => 'TCH0002']));
        $user = DB::table('users')->insertGetId($this->row('users'));
        DB::table('teachers')->where('teacher_code', 'TCH0001')->update(['user_id' => $user]);
        foreach ([
            [fn () => DB::table('teachers')->where('teacher_code', 'TCH0002')->update(['user_id' => $user]), 1062],
            [fn () => DB::table('teachers')->where('teacher_code', 'TCH0002')->update(['user_id' => $user + 100]), 1452],
            [fn () => DB::table('users')->where('id', $user)->delete(), 1451],
            [fn () => DB::table('users')->where('id', $user)->update(['id' => $user + 100]), 1451],
        ] as [$operation, $code]) {
            try {
                $operation();
                $this->fail('Expected FK/unique rejection.');
            } catch (QueryException $error) {
                $this->assertSame($code, $error->errorInfo[1]);
            }
        }
        $this->assertSame(2, DB::table('teachers')->count());
    }

    public function test_models_relationships_casts_microseconds_and_guarded_privileged_fields(): void
    {
        $this->migrateFoundation();
        $user = User::forceCreate($this->row('users'));
        DB::table('teachers')->insert($this->row('teachers') + ['user_id' => $user->id]);
        foreach (['2026_12_29_010000_merge_teacher_profiles_into_users.php', '2026_12_29_010100_retire_legacy_teachers.php'] as $file) {
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'foundation_testing', '--path' => 'database/migrations/'.$file, '--force' => true]), Artisan::output());
        }
        $teacher = Teacher::findOrFail($user->id);
        $this->assertTrue($user->teacher->is($teacher));
        $this->assertTrue($teacher->user->is($user));
        $this->assertInstanceOf(CarbonImmutable::class, $teacher->dob);
        $this->assertTrue($user->fresh()->must_change_password);
        $this->assertSame(1, $user->fresh()->auth_version);
        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('remember_token', $user->toArray());
        $this->assertTrue(password_verify('synthetic-password', $user->password));
        $school = SchoolProfile::create($this->row('school_profile'));
        $this->assertSame(1, $school->id);
        $this->assertSame(1, $school->fresh()->profile_revision);
        $student = Student::forceCreate($this->row('students'));
        $this->assertInstanceOf(CarbonImmutable::class, $student->dob);
        $this->assertInstanceOf(CarbonImmutable::class, $student->admission_date);
        $this->assertSame(1, $student->fresh()->identity_revision);
        $session = AcademicSession::create($this->row('academic_sessions'));
        $this->assertInstanceOf(CarbonImmutable::class, $session->starts_on);
        $this->assertNull($session->fresh()->active_guard);
        $class = SchoolClass::create($this->row('classes'));
        $section = Section::create($this->row('sections'));
        $this->assertTrue($class->fresh()->is_active);
        $this->assertTrue($section->fresh()->is_active);
        $this->assertSame(0, $class->fresh()->display_order);
        $student->created_at = '2026-12-22 01:02:03.123456';
        $student->save();
        $this->assertSame('123456', $student->fresh()->created_at->format('u'));
        foreach ([[$user, ['role', 'status', 'auth_version', 'must_change_password']], [$teacher, ['user_id', 'teacher_code', 'employment_status']], [$student, ['student_code', 'identity_revision', 'status']], [$session, ['status', 'active_guard']]] as [$model, $fields]) {
            foreach ($fields as $field) {
                $this->assertFalse($model->isFillable($field));
            }
        }
        DB::table('users')->insert(array_replace($this->row('users'), ['username' => 'no-email-1', 'email' => null, 'role' => 'Admin']));
        DB::table('users')->insert(array_replace($this->row('users'), ['username' => 'no-email-2', 'email' => null, 'role' => 'Admin']));
        $this->assertSame(3, User::count());
        $factoryUser = User::factory()->create();
        $this->assertSame('Admin', $factoryUser->role);
        $this->assertMatchesRegularExpression('/^[!-?A-~]{3,50}$/', $factoryUser->username);
    }

    private function row(string $table): array
    {
        return match ($table) {
            'school_profile' => ['name' => 'Synthetic School', 'address' => 'Test Address', 'phone' => '0000000000', 'principal_name' => 'Synthetic Principal'],
            'users' => ['name' => 'Synthetic Teacher', 'username' => 'teacher.one', 'email' => 'teacher@example.test', 'password' => 'synthetic-password', 'role' => 'Teacher'],
            'teachers' => ['teacher_code' => 'TCH0001', 'full_name' => 'Synthetic Teacher', 'gender' => 'Test label', 'dob' => '1990-01-01', 'phone' => '0000000000', 'address' => 'Test Address', 'qualification' => 'Test Qualification', 'designation' => 'Teacher', 'joining_date' => '2020-01-01'],
            'students' => ['student_code' => 'ST000001', 'full_name' => 'Synthetic Student', 'dob' => '2010-01-01', 'gender' => 'Test label', 'admission_date' => '2025-01-01', 'guardian_name' => 'Synthetic Guardian', 'guardian_contact' => '0000000000', 'address' => 'Test Address'],
            'academic_sessions' => ['label' => '2083', 'starts_on' => '2026-04-14', 'ends_on' => '2027-04-13'],
            'classes' => ['name' => 'Class 9', 'name_normalized' => 'class 9'],
            'sections' => ['name' => 'A', 'name_normalized' => 'a'],
        };
    }
}
