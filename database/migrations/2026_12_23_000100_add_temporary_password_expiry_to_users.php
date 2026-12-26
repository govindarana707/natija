<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::connection($this->getConnection())->statement('ALTER TABLE users
            ADD COLUMN temporary_password_expires_at DATETIME(6) NULL DEFAULT NULL AFTER must_change_password,
            ADD CONSTRAINT ck_users_temporary_expiry CHECK (must_change_password=1 OR temporary_password_expires_at IS NULL)');
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->table('users')->whereNotNull('temporary_password_expires_at')->exists()) {
            throw new RuntimeException('Rollback refused: temporary credential expiry metadata is in use.');
        }
        $db->statement('ALTER TABLE users DROP CHECK ck_users_temporary_expiry, DROP COLUMN temporary_password_expires_at');
    }
};
