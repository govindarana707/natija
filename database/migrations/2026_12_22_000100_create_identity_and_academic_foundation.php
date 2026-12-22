<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['school_profile', 'teachers', 'students', 'academic_sessions', 'classes', 'sections'];

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = Schema::connection($db->getName());
        if ($db->getDriverName() !== 'mysql') {
            throw new RuntimeException('Foundation requires MySQL 8.4.3 or later, not SQLite or MariaDB.');
        }
        $version = $db->selectOne('SELECT VERSION() AS version')->version;
        if (str_contains(strtolower($version), 'mariadb') || version_compare($version, '8.4.3', '<')) {
            throw new RuntimeException('Foundation requires MySQL 8.4.3 or later.');
        }
        if ($db->selectOne('SELECT @@session.time_zone AS timezone')->timezone !== '+00:00') {
            throw new RuntimeException('Foundation requires a UTC (+00:00) database connection.');
        }
        if (! $schema->hasTable('users') || $db->table('users')->exists()) {
            throw new RuntimeException('Foundation requires an empty starter users table; approve a legacy username/role backfill before migrating populated accounts.');
        }
        if ($schema->hasColumn('users', 'username')) {
            throw new RuntimeException('Foundation users extensions already exist; reconcile migration state first.');
        }
        $columns = $schema->getColumnListing('users');
        $expected = ['id', 'name', 'email', 'email_verified_at', 'password', 'remember_token', 'created_at', 'updated_at'];
        sort($columns);
        sort($expected);
        if ($columns !== $expected || ! $schema->hasIndex('users', 'users_email_unique', 'unique')) {
            throw new RuntimeException('Unexpected starter users schema; review before any foundation DDL.');
        }
        $storage = $db->selectOne("SELECT ENGINE AS engine, TABLE_COLLATION AS collation FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users'");
        if ($storage->engine !== 'InnoDB' || ! str_starts_with($storage->collation, 'utf8mb4_')) {
            throw new RuntimeException('Starter users must already use InnoDB and utf8mb4; review any conversion separately.');
        }
        foreach (self::TABLES as $table) {
            if ($schema->hasTable($table)) {
                throw new RuntimeException("Foundation table {$table} already exists; no existing data was altered.");
            }
        }

        $schema->create('school_profile', function (Blueprint $table) {
            $this->storage($table);
            $table->unsignedBigInteger('id')->default(1)->primary();
            $table->string('name', 150);
            $table->string('address');
            $table->string('phone', 30);
            $table->string('email', 254)->nullable();
            $table->string('principal_name', 150);
            $table->string('logo_path')->nullable();
            $table->unsignedBigInteger('profile_revision')->default(1);
            $this->timestamps($table);
        });
        $db->statement("ALTER TABLE users
            DROP INDEX users_email_unique,
            MODIFY email VARCHAR(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL DEFAULT NULL,
            MODIFY created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
            MODIFY updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
            ADD username VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            ADD role VARCHAR(10) NOT NULL,
            ADD status VARCHAR(10) NOT NULL DEFAULT 'Active',
            ADD must_change_password TINYINT(1) NOT NULL DEFAULT 1,
            ADD password_changed_at DATETIME(6) NULL,
            ADD auth_version BIGINT UNSIGNED NOT NULL DEFAULT 1,
            ADD disabled_at DATETIME(6) NULL,
            ADD UNIQUE KEY uq_users_1 (username),
            ADD UNIQUE KEY uq_users_2 (email),
            ADD INDEX users_role_status_index (role, status),
            ENGINE=InnoDB");
        $schema->create('teachers', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->unique('uq_teachers_1');
            $table->char('teacher_code', 7)->collation('utf8mb4_bin')->unique('uq_teachers_2');
            $table->string('full_name', 150);
            $table->string('gender', 30);
            $table->date('dob');
            $table->string('phone', 30);
            $table->string('email', 254)->nullable();
            $table->string('address');
            $table->string('qualification', 150);
            $table->string('designation', 100);
            $table->date('joining_date');
            $table->string('photo_path')->nullable();
            $table->string('employment_status', 20)->default('Active')->index();
            $this->timestamps($table);
            $table->foreign('user_id', 'fk_teachers_1')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $schema->create('students', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->char('student_code', 8)->collation('utf8mb4_bin')->unique('uq_students_1');
            $table->string('full_name', 150)->index();
            $table->date('dob');
            $table->string('gender', 30);
            $table->date('admission_date');
            $table->string('guardian_name', 150);
            $table->string('guardian_contact', 50);
            $table->string('student_contact', 50)->nullable();
            $table->string('address');
            $table->string('email', 254)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('status', 20)->default('Active')->index();
            $table->unsignedBigInteger('identity_revision')->default(1);
            $this->timestamps($table);
        });
        $schema->create('academic_sessions', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->string('label', 30)->collation('utf8mb4_bin')->unique('uq_academic_sessions_1');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 12)->default('Planned');
            $table->unsignedTinyInteger('active_guard')->nullable()->storedAs("IF(status='Active',1,NULL)")->unique('uq_academic_sessions_2');
            $table->index(['starts_on', 'ends_on']);
            $this->timestamps($table);
        });
        $schema->create('classes', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->string('name', 60);
            $table->string('name_normalized', 60)->collation('utf8mb4_bin')->unique('uq_classes_1');
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
        });
        $schema->create('sections', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->string('name', 40);
            $table->string('name_normalized', 40)->collation('utf8mb4_bin')->unique('uq_sections_1');
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
        });
        foreach ($this->checks() as $table => $checks) {
            foreach ($checks as $name => $expression) {
                $db->statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` CHECK ({$expression})");
            }
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = Schema::connection($db->getName());
        // MySQL DDL auto-commits: reject a destructive rollback before any DDL.
        foreach (['users', ...self::TABLES] as $table) {
            if ($db->table($table)->exists()) {
                throw new RuntimeException("Rollback refused: {$table} contains data. Preserve/export records and use a reviewed forward migration.");
            }
        }
        foreach (array_reverse(self::TABLES) as $table) {
            $schema->drop($table);
        }
        foreach (array_keys($this->checks()['users']) as $name) {
            $db->statement("ALTER TABLE users DROP CHECK `{$name}`");
        }
        $db->statement('ALTER TABLE users
            DROP INDEX uq_users_1, DROP INDEX uq_users_2, DROP INDEX users_role_status_index,
            DROP COLUMN username, DROP COLUMN role, DROP COLUMN status,
            DROP COLUMN must_change_password, DROP COLUMN password_changed_at,
            DROP COLUMN auth_version, DROP COLUMN disabled_at,
            MODIFY email VARCHAR(255) NOT NULL,
            MODIFY created_at TIMESTAMP NULL DEFAULT NULL,
            MODIFY updated_at TIMESTAMP NULL DEFAULT NULL,
            ADD UNIQUE KEY users_email_unique (email)');
    }

    private function storage(Blueprint $table): void
    {
        $table->engine('InnoDB');
        $table->charset('utf8mb4');
        $table->collation('utf8mb4_0900_ai_ci');
    }

    private function timestamps(Blueprint $table): void
    {
        $table->dateTime('created_at', 6)->useCurrent();
        $table->dateTime('updated_at', 6)->useCurrent();
    }

    private function checks(): array
    {
        return [
            'school_profile' => [
                'ck_school_profile_singleton' => 'id = 1',
                'ck_school_profile_revision' => 'profile_revision >= 1',
            ],
            'users' => [
                'ck_users_must_change_password' => 'must_change_password IN (0,1)',
                'ck_users_role' => "role IN ('Admin','Teacher')",
                'ck_users_status' => "status IN ('Active','Disabled')",
                'ck_users_username_format' => "REGEXP_LIKE(username,'^[!-?A-~]{3,50}$','c') AND username = LOWER(username) COLLATE utf8mb4_bin",
                'ck_users_email_namespace' => "email IS NULL OR (LOCATE('@',email) > 1 AND CHAR_LENGTH(email)=CHAR_LENGTH(TRIM(email)) AND email = LOWER(email) COLLATE utf8mb4_bin)",
                'ck_users_auth_version' => 'auth_version >= 1',
            ],
            'teachers' => [
                'ck_teachers_code' => "REGEXP_LIKE(teacher_code,'^TCH[0-9]{4}$','c') AND SUBSTRING(teacher_code,4) <> '0000'",
                'ck_teachers_dates' => 'dob <= joining_date',
                'ck_teachers_employment_status' => "employment_status IN ('Active','OnLeave','Left','Retired')",
            ],
            'students' => [
                'ck_students_code' => "REGEXP_LIKE(student_code,'^ST[0-9]{6}$','c') AND SUBSTRING(student_code,3) <> '000000'",
                'ck_students_dates' => 'dob <= admission_date',
                'ck_students_status' => "status IN ('Active','Archived')",
                'ck_students_revision' => 'identity_revision >= 1',
            ],
            'academic_sessions' => [
                'ck_academic_sessions_status' => "status IN ('Planned','Active','Completed','Archived')",
                'ck_academic_sessions_dates' => 'ends_on >= starts_on',
            ],
            'classes' => ['ck_classes_is_active' => 'is_active IN (0,1)'],
            'sections' => ['ck_sections_is_active' => 'is_active IN (0,1)'],
        ];
    }
};
