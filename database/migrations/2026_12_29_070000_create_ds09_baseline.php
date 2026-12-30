<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'mysql' || array_diff($db->getSchemaBuilder()->getTableListing($db->getDatabaseName(), false), ['migrations'])) {
            throw new RuntimeException('DS09 is a clean development baseline. Verify an isolated schema, then explicitly reset the authorized local database.');
        }
        $schema = require __DIR__.'/../schema/ds09.php';
        foreach ($schema as $statements) {
            foreach ($statements as $sql) {
                $db->unprepared($sql);
            }
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = require __DIR__.'/../schema/ds09.php';
        foreach (array_keys($schema['tables']) as $table) {
            if ($db->table($table)->exists()) {
                throw new RuntimeException('Populated academic schema cannot be rolled back. Use the explicitly approved development reset procedure.');
            }
        }
        $foreign = $db->select('SELECT TABLE_NAME,CONSTRAINT_NAME FROM information_schema.referential_constraints WHERE CONSTRAINT_SCHEMA=DATABASE()');
        foreach ($foreign as $key) {
            $db->statement("ALTER TABLE `{$key->TABLE_NAME}` DROP FOREIGN KEY `{$key->CONSTRAINT_NAME}`");
        }
        foreach (array_reverse(array_keys($schema['tables'])) as $table) {
            $db->getSchemaBuilder()->drop($table);
        }
    }
};
