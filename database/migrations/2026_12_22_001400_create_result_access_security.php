<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = Schema::connection($db->getName());
        foreach (['result_lookup_keys', 'result_access_grants'] as $table) {
            if ($schema->hasTable($table)) {
                throw new RuntimeException("Security table {$table} already exists; review migration state.");
            }
        }
        if ($schema->hasColumn('sessions', 'auth_version')) {
            throw new RuntimeException('Session extension already exists; review migration state.');
        }
        $storage = $db->selectOne("SELECT TABLE_COLLATION AS collation FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sessions'");
        $id = $db->selectOne("SELECT COLLATION_NAME AS collation FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sessions' AND COLUMN_NAME='id'");
        if (! $storage || ! $id || $id->collation !== $storage->collation || ! str_starts_with($storage->collation, 'utf8mb4_')) {
            throw new RuntimeException('Unexpected starter session collation; review before DDL.');
        }
        if ($db->table('sessions as s')->leftJoin('users as u', 'u.id', '=', 's.user_id')->whereNotNull('s.user_id')->whereNull('u.id')->exists()) {
            throw new RuntimeException('Session user orphans require an approved backfill before DDL.');
        }
        $db->statement('ALTER TABLE sessions MODIFY id VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            ADD auth_version BIGINT UNSIGNED NULL DEFAULT NULL,
            ADD CONSTRAINT fk_sessions_1 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT');
        $schema->create('result_lookup_keys', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('publication_id')->index();
            $table->unsignedBigInteger('student_result_id')->index();
            $table->string('key_version', 40)->collation('utf8mb4_bin');
            $table->binary('lookup_digest', 32, true);
            $table->unsignedBigInteger('identity_revision');
            $this->timestamps($table);
            $table->unique(['key_version', 'lookup_digest'], 'uq_result_lookup_keys_1');
            $table->unique(['publication_id', 'student_result_id', 'key_version'], 'uq_result_lookup_keys_2');
            $table->foreign('publication_id', 'fk_result_lookup_keys_1')->references('id')->on('publications')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('student_result_id', 'fk_result_lookup_keys_2')->references('id')->on('student_results')->restrictOnDelete()->restrictOnUpdate();
        });
        $schema->create('result_access_grants', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->string('session_id')->collation('utf8mb4_bin');
            $table->binary('token_digest', 32, true)->unique('uq_result_access_grants_1');
            $table->unsignedBigInteger('publication_id')->index();
            $table->unsignedBigInteger('student_result_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('identity_revision');
            $table->unsignedBigInteger('grant_epoch');
            $table->dateTime('issued_at', 6);
            $table->dateTime('expires_at', 6);
            $table->dateTime('revoked_at', 6)->nullable();
            $table->string('revoke_reason', 100)->nullable();
            $this->timestamps($table);
            $table->index(['session_id', 'expires_at']);
            $table->index('expires_at');
            $table->index(['student_id', 'identity_revision']);
            $table->foreign('session_id', 'fk_result_access_grants_1')->references('id')->on('sessions')->cascadeOnDelete()->restrictOnUpdate();
            $table->foreign('publication_id', 'fk_result_access_grants_2')->references('id')->on('publications')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('student_result_id', 'fk_result_access_grants_3')->references('id')->on('student_results')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('student_id', 'fk_result_access_grants_4')->references('id')->on('students')->restrictOnDelete()->restrictOnUpdate();
        });
        $db->statement('ALTER TABLE result_lookup_keys ADD CONSTRAINT ck_result_lookup_keys_revision CHECK (identity_revision>=1)');
        $db->statement('ALTER TABLE result_access_grants ADD CONSTRAINT ck_result_access_grants_time CHECK (expires_at=DATE_ADD(issued_at,INTERVAL 15 MINUTE) AND identity_revision>=1 AND grant_epoch>=1)');
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = Schema::connection($db->getName());
        foreach (['result_lookup_keys', 'result_access_grants'] as $table) {
            if ($db->table($table)->exists()) {
                throw new RuntimeException("Rollback refused: {$table} contains security records.");
            }
        }
        if ($db->table('sessions')->whereNotNull('auth_version')->exists()) {
            throw new RuntimeException('Rollback refused: session revocation epochs would be lost.');
        }
        $collation = $db->selectOne("SELECT TABLE_COLLATION AS collation FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sessions'")->collation;
        if (! preg_match('/^utf8mb4_[a-z0-9_]+$/D', $collation)) {
            throw new RuntimeException('Unexpected session table collation; review rollback.');
        }
        if ($db->select("SELECT id COLLATE {$collation} AS session_key FROM sessions GROUP BY session_key HAVING COUNT(*)>1 LIMIT 1")) {
            throw new RuntimeException('Rollback refused: session identities collide under the original collation.');
        }
        $schema->drop('result_access_grants');
        $schema->drop('result_lookup_keys');
        $db->statement("ALTER TABLE sessions DROP FOREIGN KEY fk_sessions_1, DROP COLUMN auth_version,
            MODIFY id VARCHAR(255) CHARACTER SET utf8mb4 COLLATE {$collation} NOT NULL");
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
};
