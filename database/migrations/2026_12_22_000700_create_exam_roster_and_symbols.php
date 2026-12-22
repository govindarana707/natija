<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['exam_participants', 'participant_symbols', 'participant_subjects'];

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = Schema::connection($db->getName());
        foreach (self::TABLES as $table) {
            if ($schema->hasTable($table)) {
                throw new RuntimeException("Examination table {$table} already exists; review migration state before DDL.");
            }
        }
        $schema->create('exam_participants', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('exam_class_id');
            $table->unsignedBigInteger('class_offering_id');
            $table->unsignedBigInteger('enrollment_id')->index();
            $table->unsignedBigInteger('cohort_id');
            $table->string('roster_status', 10)->default('Included');
            $table->string('reason', 500);
            $table->json('identity_snapshot');
            $table->string('roll_snapshot', 4)->nullable();
            $table->unsignedBigInteger('roster_revision')->default(1);
            $table->unsignedBigInteger('recorded_by');
            $table->unsignedBigInteger('exam_id');
            $table->unsignedBigInteger('student_id');
            $this->timestamps($table);
            $table->unique(['exam_id', 'student_id'], 'uq_exam_participants_1');
            $table->unique(['id', 'exam_class_id', 'class_offering_id', 'cohort_id'], 'uq_exam_participants_2');
            $table->unique(['id', 'exam_class_id'], 'uq_exam_participants_3');
            $table->foreign('recorded_by', 'fk_exam_participants_1')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['exam_class_id', 'exam_id', 'class_offering_id'], 'fk_exam_participants_2')->references(['id', 'exam_id', 'class_offering_id'])->on('exam_classes')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['enrollment_id', 'student_id', 'class_offering_id', 'cohort_id'], 'fk_exam_participants_3')->references(['id', 'student_id', 'class_offering_id', 'cohort_id'])->on('enrollments')->restrictOnDelete()->restrictOnUpdate();
        });
        $schema->create('participant_symbols', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('participant_id')->index();
            $table->string('symbol', 30)->collation('utf8mb4_bin')->unique('uq_participant_symbols_1');
            $table->string('allocation_mode', 10);
            $table->unsignedSmallInteger('allocation_bs_year')->nullable();
            $table->boolean('is_current')->default(true);
            $table->unsignedTinyInteger('current_guard')->nullable()->storedAs('IF(is_current=1,1,NULL)');
            $table->unsignedBigInteger('allocated_by');
            $table->dateTime('allocated_at', 6);
            $table->string('correction_reason', 500)->nullable();
            $this->timestamps($table);
            $table->unique(['participant_id', 'current_guard'], 'uq_participant_symbols_2');
            $table->foreign('participant_id', 'fk_participant_symbols_1')->references('id')->on('exam_participants')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('allocated_by', 'fk_participant_symbols_2')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $schema->create('participant_subjects', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('participant_id');
            $table->unsignedBigInteger('exam_class_id');
            $table->unsignedBigInteger('class_offering_id');
            $table->unsignedBigInteger('cohort_id');
            $table->unsignedBigInteger('exam_subject_id');
            $table->unsignedBigInteger('choice_id')->nullable();
            $table->boolean('is_applicable')->default(true);
            $table->string('reason', 500)->nullable();
            $this->timestamps($table);
            $table->unique(['participant_id', 'exam_subject_id'], 'uq_participant_subjects_1');
            $table->unique(['id', 'exam_subject_id', 'cohort_id'], 'uq_participant_subjects_2');
            $table->unique(['id', 'participant_id'], 'uq_participant_subjects_3');
            $table->index(['exam_subject_id', 'cohort_id']);
            $table->foreign(['participant_id', 'exam_class_id', 'class_offering_id', 'cohort_id'], 'fk_participant_subjects_1')->references(['id', 'exam_class_id', 'class_offering_id', 'cohort_id'])->on('exam_participants')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['exam_subject_id', 'exam_class_id', 'class_offering_id'], 'fk_participant_subjects_2')->references(['id', 'exam_class_id', 'class_offering_id'])->on('exam_subjects')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('choice_id', 'fk_participant_subjects_3')->references('id')->on('enrollment_subject_choices')->restrictOnDelete()->restrictOnUpdate();
        });
        $checks = [
            'exam_participants' => [
                'ck_exam_participants_roster_status' => "roster_status IN ('Included','Excluded')",
                'ck_exam_participants_reason_revision' => 'CHAR_LENGTH(TRIM(reason)) > 0 AND roster_revision >= 1',
                'ck_exam_participants_roll_snapshot' => "roll_snapshot IS NULL OR REGEXP_LIKE(roll_snapshot,'^[1-9][0-9]{0,3}$','c')",
            ],
            'participant_symbols' => [
                'ck_participant_symbols_is_current' => 'is_current IN (0,1)',
                'ck_participant_symbols_allocation_mode' => "allocation_mode IN ('Manual','Automatic')",
                'ck_participant_symbols_symbol_format' => "REGEXP_LIKE(symbol,'^[A-Z0-9-]{1,30}$','c')",
                'ck_participant_symbols_automatic' => "allocation_mode <> 'Automatic' OR (allocation_bs_year IS NOT NULL AND allocation_bs_year BETWEEN 1000 AND 9999 AND REGEXP_LIKE(symbol,'^[0-9]{10}$','c') AND LEFT(symbol,4)=CAST(allocation_bs_year AS CHAR) AND RIGHT(symbol,6) <> '000000')",
            ],
            'participant_subjects' => [
                'ck_participant_subjects_is_applicable' => 'is_applicable IN (0,1)',
                'ck_participant_subjects_excluded_reason' => 'is_applicable=1 OR (reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason)) > 0)',
            ],
        ];
        foreach ($checks as $table => $predicates) {
            foreach ($predicates as $name => $predicate) {
                $db->statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` CHECK ({$predicate})");
            }
        }
        $db->unprepared("CREATE TRIGGER trg_participant_symbols_history BEFORE UPDATE ON participant_symbols FOR EACH ROW
            BEGIN
                IF NOT (NEW.id <=> OLD.id) OR NEW.participant_id <> OLD.participant_id OR NOT (NEW.symbol <=> OLD.symbol)
                    OR NOT (CAST(NEW.allocation_mode AS BINARY) <=> CAST(OLD.allocation_mode AS BINARY)) OR NOT (NEW.allocation_bs_year <=> OLD.allocation_bs_year)
                    OR NEW.allocated_by <> OLD.allocated_by OR NEW.allocated_at <> OLD.allocated_at THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Symbol identity and allocation are immutable';
                END IF;
                IF OLD.is_current=0 AND (NEW.is_current<>0 OR NOT (CAST(NEW.correction_reason AS BINARY) <=> CAST(OLD.correction_reason AS BINARY))) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Retired symbol history cannot change or reactivate';
                END IF;
                IF OLD.is_current=1 AND NEW.is_current=0 AND (NEW.correction_reason IS NULL OR CHAR_LENGTH(TRIM(NEW.correction_reason))=0) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Symbol retirement requires a correction reason';
                END IF;
            END");
        $db->unprepared("CREATE TRIGGER trg_participant_symbols_no_delete BEFORE DELETE ON participant_symbols FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Symbol reservations cannot be deleted'");
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        foreach (self::TABLES as $table) {
            if ($db->table($table)->exists()) {
                throw new RuntimeException("Rollback refused: {$table} contains examination data.");
            }
        }
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::connection($db->getName())->drop($table);
        }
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
