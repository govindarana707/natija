<?php

use Database\Support\TeacherIdentityConsolidation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/../support/TeacherIdentityConsolidation.php';

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = $db->getSchemaBuilder();
        TeacherIdentityConsolidation::preflight($db);
        if ($schema->hasColumn('users', 'teacher_code')) {
            throw new RuntimeException('Partial DS03 expansion detected; inspect/forward-repair before retry.');
        }
        $schema->table('users', function (Blueprint $t) {
            $t->unique(['id', 'role'], 'uq_users_id_role');
            $t->unsignedBigInteger('legacy_teacher_id')->nullable()->unique('uq_users_legacy_teacher');
            $t->char('teacher_code', 7)->nullable()->collation('utf8mb4_bin')->unique('uq_users_teacher_code');
            $t->string('full_name', 150)->nullable()->collation('utf8mb4_0900_ai_ci');
            $t->string('gender', 30)->nullable()->collation('utf8mb4_0900_ai_ci');
            $t->date('dob')->nullable();
            $t->string('phone', 30)->nullable()->collation('utf8mb4_0900_ai_ci');
            $t->string('profile_email', 254)->nullable()->collation('utf8mb4_0900_ai_ci');
            $t->string('address')->nullable()->collation('utf8mb4_0900_ai_ci');
            $t->string('qualification', 150)->nullable()->collation('utf8mb4_0900_ai_ci');
            $t->string('designation', 100)->nullable()->collation('utf8mb4_0900_ai_ci');
            $t->date('joining_date')->nullable();
            $t->string('photo_path')->nullable()->collation('utf8mb4_0900_ai_ci');
            $t->string('employment_status', 20)->nullable()->collation('utf8mb4_0900_ai_ci')->index('ix_users_employment');
            $t->dateTime('teacher_created_at', 6)->nullable();
            $t->dateTime('teacher_updated_at', 6)->nullable();
        });
        $db->transaction(function () use ($db): void {
            foreach ($db->table('teachers')->orderBy('id')->get() as $teacher) {
                $profile = [];
                foreach (TeacherIdentityConsolidation::PROFILE as $old => $new) {
                    $profile[$new] = $teacher->$old;
                }
                // No users timestamp, credential, role, status or revocation field is updated.
                $db->table('users')->where('id', $teacher->user_id)->update($profile);
            }
            TeacherIdentityConsolidation::verifyProfiles($db);
            if ($db->table('teachers')->exists() && $db->getSchemaBuilder()->hasTable('audit_events')) {
                $db->table('audit_events')->insert([
                    'actor_kind' => 'System', 'action' => 'ds03.teacher_profiles_merged', 'entity_type' => 'Schema',
                    'correlation_id' => (string) Str::uuid(),
                    'reason' => 'Owner-authorized DS03 Teacher/User consolidation; existing account credentials retained.',
                    'after_data' => json_encode(['profiles' => $db->table('teachers')->count()], JSON_THROW_ON_ERROR),
                ]);
            }
        });
        $db->statement("ALTER TABLE users ADD CONSTRAINT ck_users_teacher_profile CHECK (
            (BINARY role='Teacher' AND teacher_code IS NOT NULL AND full_name IS NOT NULL AND gender IS NOT NULL
            AND dob IS NOT NULL AND phone IS NOT NULL AND address IS NOT NULL AND qualification IS NOT NULL
            AND designation IS NOT NULL AND joining_date IS NOT NULL AND employment_status IS NOT NULL
            AND teacher_created_at IS NOT NULL AND teacher_updated_at IS NOT NULL)
            OR (BINARY role='Admin' AND teacher_code IS NULL AND legacy_teacher_id IS NULL))");
        $db->statement("ALTER TABLE users ADD CONSTRAINT ck_users_teacher_values CHECK (
            (teacher_code IS NULL OR (REGEXP_LIKE(teacher_code,'^TCH[0-9]{4}$','c') AND SUBSTRING(teacher_code,4)<>'0000'))
            AND (employment_status IS NULL OR employment_status IN ('Active','OnLeave','Left','Retired'))
            AND (dob IS NULL OR dob<=joining_date))");
        if ($schema->hasTable('teacher_assignments')) {
            $db->statement('ALTER TABLE teacher_assignments DROP FOREIGN KEY fk_teacher_assignments_1');
            $db->statement('UPDATE teacher_assignments a JOIN teachers t ON t.id=a.teacher_id SET a.teacher_id=t.user_id');
            $db->statement('ALTER TABLE teacher_assignments RENAME COLUMN teacher_id TO teacher_user_id');
            $db->statement("ALTER TABLE teacher_assignments ADD teacher_role VARCHAR(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS ('Teacher') STORED");
            $db->statement('ALTER TABLE teacher_assignments ADD CONSTRAINT fk_teacher_assignments_user FOREIGN KEY (teacher_user_id,teacher_role) REFERENCES users(id,role) ON DELETE RESTRICT ON UPDATE RESTRICT');
        }
        $db->unprepared("CREATE TRIGGER trg_users_teacher_identity BEFORE UPDATE ON users FOR EACH ROW
            BEGIN IF OLD.teacher_code IS NOT NULL AND (NOT(NEW.id<=>OLD.id) OR NOT(NEW.teacher_code<=>OLD.teacher_code)
            OR NOT(NEW.legacy_teacher_id<=>OLD.legacy_teacher_id) OR BINARY NEW.role<>BINARY OLD.role)
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Teacher identity is immutable'; END IF; END");
        $db->unprepared("CREATE TRIGGER trg_users_teacher_no_delete BEFORE DELETE ON users FOR EACH ROW
            BEGIN IF OLD.teacher_code IS NOT NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Retain Teacher identity; disable account instead'; END IF; END");
        foreach (['INSERT', 'UPDATE', 'DELETE'] as $event) {
            $db->unprepared('CREATE TRIGGER trg_teachers_ds03_'.strtolower($event)." BEFORE $event ON teachers FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Legacy Teacher store is frozen after DS03 expansion'");
        }
    }

    public function down(): void
    {
        throw new RuntimeException('DS03 preserves populated identities: use checkpoint verification and reviewed forward repair, not destructive down().');
    }
};
