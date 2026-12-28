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
        Schema::connection($db->getName())->table('exam_participants', function (Blueprint $table) {
            $table->unsignedBigInteger('optional_zero_confirmed_by')->nullable();
            $table->dateTime('optional_zero_confirmed_at', 6)->nullable();
            $table->foreign('optional_zero_confirmed_by', 'fk_participants_optional_zero')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $db->statement('ALTER TABLE exam_participants ADD CONSTRAINT ck_participants_optional_zero CHECK ((optional_zero_confirmed_by IS NULL) = (optional_zero_confirmed_at IS NULL))');
        $db->unprepared("CREATE TRIGGER trg_optional_zero_frozen BEFORE UPDATE ON exam_participants FOR EACH ROW
            BEGIN
                IF (NOT (NEW.optional_zero_confirmed_by <=> OLD.optional_zero_confirmed_by) OR NOT (NEW.optional_zero_confirmed_at <=> OLD.optional_zero_confirmed_at))
                    AND EXISTS (SELECT 1 FROM exam_classes WHERE id=OLD.exam_class_id AND roster_confirmed_at IS NOT NULL) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Finalized optional confirmation is immutable';
                END IF;
            END");
        // Derived provisional confirmation is invalidated by all applicability inputs, even direct SQL changes.
        foreach (['INSERT' => 'NEW', 'UPDATE' => 'NEW', 'DELETE' => 'OLD'] as $event => $row) {
            $extra = $event === 'UPDATE' ? ' OR p.enrollment_id=OLD.enrollment_id' : '';
            $db->unprepared('CREATE TRIGGER trg_zero_choices_'.strtolower($event)." AFTER {$event} ON enrollment_subject_choices FOR EACH ROW
                UPDATE exam_participants p JOIN exam_classes c ON c.id=p.exam_class_id
                SET p.optional_zero_confirmed_by=NULL,p.optional_zero_confirmed_at=NULL
                WHERE (p.enrollment_id={$row}.enrollment_id {$extra}) AND c.roster_confirmed_at IS NULL AND p.optional_zero_confirmed_at IS NOT NULL");
            $extra = $event === 'UPDATE' ? ' OR p.exam_class_id=OLD.exam_class_id' : '';
            $db->unprepared('CREATE TRIGGER trg_zero_subjects_'.strtolower($event)." AFTER {$event} ON exam_subjects FOR EACH ROW
                UPDATE exam_participants p JOIN exam_classes c ON c.id=p.exam_class_id
                SET p.optional_zero_confirmed_by=NULL,p.optional_zero_confirmed_at=NULL
                WHERE (p.exam_class_id={$row}.exam_class_id {$extra}) AND c.roster_confirmed_at IS NULL AND p.optional_zero_confirmed_at IS NOT NULL");
        }
        $db->unprepared('CREATE TRIGGER trg_zero_enrollment AFTER UPDATE ON enrollments FOR EACH ROW
            UPDATE exam_participants p JOIN exam_classes c ON c.id=p.exam_class_id
            SET p.optional_zero_confirmed_by=NULL,p.optional_zero_confirmed_at=NULL
            WHERE p.enrollment_id=NEW.id AND c.roster_confirmed_at IS NULL AND p.optional_zero_confirmed_at IS NOT NULL');
        $db->unprepared('CREATE TRIGGER trg_zero_reference AFTER UPDATE ON examinations FOR EACH ROW
            BEGIN IF NOT (NEW.starts_on <=> OLD.starts_on) THEN
                UPDATE exam_participants p JOIN exam_classes c ON c.id=p.exam_class_id
                SET p.optional_zero_confirmed_by=NULL,p.optional_zero_confirmed_at=NULL
                WHERE p.exam_id=NEW.id AND c.roster_confirmed_at IS NULL AND p.optional_zero_confirmed_at IS NOT NULL;
            END IF; END');
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->table('exam_participants')->whereNotNull('optional_zero_confirmed_at')->exists()) {
            throw new RuntimeException('Rollback refused: optional confirmation history exists.');
        }
        foreach (['trg_optional_zero_frozen', 'trg_zero_enrollment', 'trg_zero_reference', 'trg_zero_choices_insert', 'trg_zero_choices_update', 'trg_zero_choices_delete', 'trg_zero_subjects_insert', 'trg_zero_subjects_update', 'trg_zero_subjects_delete'] as $trigger) {
            $db->unprepared("DROP TRIGGER {$trigger}");
        }
        $db->statement('ALTER TABLE exam_participants DROP CHECK ck_participants_optional_zero, DROP FOREIGN KEY fk_participants_optional_zero, DROP COLUMN optional_zero_confirmed_by, DROP COLUMN optional_zero_confirmed_at');
    }
};
