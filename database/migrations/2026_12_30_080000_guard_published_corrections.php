<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->install(true);
    }

    public function down(): void
    {
        $this->install(false);
    }

    private function install(bool $upgrade): void
    {
        $db = DB::connection($this->getConnection());
        $baseline = require __DIR__.'/../schema/ds09.php';
        $amend = require __DIR__.'/../schema/republication.php';

        foreach ($baseline['triggers'] as $original) {
            if (! preg_match('/^CREATE TRIGGER (trg_marks_transition|trg_result_seal|trg_class_workflow) BEFORE UPDATE ON (\w+) /', $original, $match)) {
                continue;
            }
            [, $name, $table] = $match;
            $replacement = $upgrade ? $amend($name, $original) : $original;
            // MySQL DDL commits implicitly. Block writes even during a failed replacement.
            $guard = $name.'_maintenance';
            $db->unprepared("CREATE TRIGGER {$guard} BEFORE UPDATE ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Result guard maintenance'");
            try {
                $db->unprepared("DROP TRIGGER {$name}");
                try {
                    $db->unprepared($replacement);
                } catch (Throwable $error) {
                    $db->unprepared($upgrade ? $original : $amend($name, $original));
                    throw $error;
                }
            } finally {
                if ($db->table('information_schema.TRIGGERS')->whereRaw('TRIGGER_SCHEMA=DATABASE()')->where('TRIGGER_NAME', $name)->exists()) {
                    $db->unprepared("DROP TRIGGER {$guard}");
                }
            }
        }
    }
};
