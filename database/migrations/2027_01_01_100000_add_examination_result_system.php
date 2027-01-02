<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        // Existing publications used both metrics. Never rewrite their sealed snapshots.
        $db->statement("ALTER TABLE examinations ADD result_system VARCHAR(10) COLLATE utf8mb4_0900_bin NOT NULL DEFAULT 'Legacy' AFTER type_code,
            ADD CONSTRAINT ck_exam_result_system CHECK (result_system IN ('GPA','Percentage','Legacy'))");
        $db->unprepared(<<<'SQL'
CREATE TRIGGER trg_exam_result_system BEFORE UPDATE ON examinations FOR EACH ROW
BEGIN
    IF NEW.result_system <> OLD.result_system AND (
        NEW.result_system = 'Legacy' OR OLD.status NOT IN ('Draft','Scheduled','In Progress','Marks Entry')
        OR EXISTS (SELECT 1 FROM exam_classes c WHERE c.exam_id = OLD.id AND c.result_state <> 'Pending')
        OR EXISTS (SELECT 1 FROM exam_classes c JOIN marks m ON m.exam_class_id = c.id
                   WHERE c.exam_id = OLD.id AND (m.revision > 1 OR m.status <> 'Pending' OR m.author_id IS NOT NULL
                   OR m.theory_mark IS NOT NULL OR m.practical_mark IS NOT NULL OR m.theory_absent OR m.practical_absent))
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Examination result system is locked';
    END IF;
END
SQL);
        $db->statement("ALTER TABLE examinations ALTER COLUMN result_system SET DEFAULT 'GPA'");
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->table('examinations')->where('result_system', '<>', 'Legacy')->exists()) {
            throw new RuntimeException('Restore the pre-migration backup to preserve selected result systems.');
        }
        $db->unprepared('DROP TRIGGER IF EXISTS trg_exam_result_system');
        $db->statement('ALTER TABLE examinations DROP CHECK ck_exam_result_system, DROP COLUMN result_system');
    }
};
