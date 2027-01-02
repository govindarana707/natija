<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Existing subject keys and active_guard retain their original uniqueness semantics.
        DB::connection($this->getConnection())->statement(<<<'SQL'
            ALTER TABLE teacher_assignments
              MODIFY subject_id BIGINT UNSIGNED NULL,
              ADD class_teacher_guard TINYINT UNSIGNED GENERATED ALWAYS AS
                (IF(subject_id IS NULL AND status='Active',1,NULL)) STORED,
              ADD CONSTRAINT ck_class_teacher_lifecycle CHECK (subject_id IS NOT NULL OR status IN ('Active','Ended')),
              ADD UNIQUE KEY uq_active_class_teacher (class_id, section_label, class_teacher_guard)
        SQL);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->table('teacher_assignments')->whereNull('subject_id')->exists()) {
            throw new RuntimeException('Class teacher history exists. Restore a verified backup before downgrading.');
        }
        $db->statement(<<<'SQL'
            ALTER TABLE teacher_assignments
              DROP INDEX uq_active_class_teacher,
              DROP CHECK ck_class_teacher_lifecycle,
              DROP COLUMN class_teacher_guard,
              MODIFY subject_id BIGINT UNSIGNED NOT NULL
        SQL);
    }
};
