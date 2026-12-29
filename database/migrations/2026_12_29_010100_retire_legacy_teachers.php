<?php

use Database\Support\TeacherIdentityConsolidation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../support/TeacherIdentityConsolidation.php';

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        TeacherIdentityConsolidation::verifyProfiles($db);
        if ($db->select("SELECT 1 FROM information_schema.key_column_usage WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='teachers' LIMIT 1")) {
            throw new RuntimeException('Cannot retire Teachers while foreign-key consumers remain.');
        }
        if ($db->getSchemaBuilder()->hasTable('teacher_assignments') && $db->table('teacher_assignments as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.teacher_user_id')->where(fn ($q) => $q->whereNull('u.id')->orWhereRaw('BINARY u.role<>?', ['Teacher']))->exists()) {
            throw new RuntimeException('Cannot retire Teachers with invalid assignment ownership.');
        }
        $db->getSchemaBuilder()->drop('teachers');
    }

    public function down(): void
    {
        throw new RuntimeException('Teacher retirement rollback needs a reviewed reconstruction from the protected checkpoint; never erase merged users.');
    }
};
