<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['exam_types', 'examinations', 'exam_classes'];

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = Schema::connection($db->getName());
        foreach (self::TABLES as $table) {
            if ($schema->hasTable($table)) {
                throw new RuntimeException("Examination table {$table} already exists; review migration state before DDL.");
            }
        }
        $schema->create('exam_types', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->string('name', 60);
            $table->string('name_normalized', 60)->collation('utf8mb4_bin')->unique('uq_exam_types_1');
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
        });
        $schema->create('examinations', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('session_id');
            $table->unsignedBigInteger('exam_type_id');
            $table->char('code', 9)->collation('utf8mb4_bin')->unique('uq_examinations_1');
            $table->string('name', 150);
            $table->string('name_normalized', 150)->collation('utf8mb4_bin');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('symbol_bs_year');
            $table->string('status', 15)->default('Draft');
            $table->dateTime('configuration_locked_at', 6)->nullable();
            $table->unsignedBigInteger('revision')->default(1);
            $table->dateTime('symbol_year_locked_at', 6)->nullable();
            $this->timestamps($table);
            $table->unique(['session_id', 'name_normalized'], 'uq_examinations_2');
            $table->unique(['id', 'session_id'], 'uq_examinations_3');
            $table->index(['session_id', 'status']);
            $table->foreign('session_id', 'fk_examinations_1')->references('id')->on('academic_sessions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('exam_type_id', 'fk_examinations_2')->references('id')->on('exam_types')->restrictOnDelete()->restrictOnUpdate();
        });
        $schema->create('exam_classes', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('exam_id');
            $table->unsignedBigInteger('session_id');
            $table->unsignedBigInteger('class_offering_id')->index();
            $table->unsignedBigInteger('grading_policy_id');
            $table->unsignedBigInteger('configuration_revision')->default(1);
            $table->unsignedBigInteger('roster_revision')->default(1);
            $table->unsignedBigInteger('source_revision')->default(1);
            $table->unsignedBigInteger('roster_confirmed_by')->nullable();
            $table->dateTime('roster_confirmed_at', 6)->nullable();
            $table->unsignedBigInteger('last_run_number')->default(0);
            $table->unsignedBigInteger('current_publication_id')->nullable()->index();
            $table->unsignedBigInteger('grant_epoch')->default(1);
            $this->timestamps($table);
            $table->unique(['exam_id', 'class_offering_id'], 'uq_exam_classes_1');
            $table->unique(['id', 'class_offering_id'], 'uq_exam_classes_2');
            $table->unique(['id', 'exam_id', 'class_offering_id'], 'uq_exam_classes_3');
            $table->foreign(['exam_id', 'session_id'], 'fk_exam_classes_1')->references(['id', 'session_id'])->on('examinations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['class_offering_id', 'session_id'], 'fk_exam_classes_2')->references(['id', 'session_id'])->on('class_offerings')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('grading_policy_id', 'fk_exam_classes_3')->references('id')->on('grading_policies')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('roster_confirmed_by', 'fk_exam_classes_4')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $checks = [
            'exam_types' => ['ck_exam_types_is_active' => 'is_active IN (0,1)'],
            'examinations' => [
                'ck_examinations_code' => "REGEXP_LIKE(code,'^EXM[0-9]{6}$','c') AND SUBSTRING(code,4) <> '000000'",
                'ck_examinations_dates' => 'ends_on >= starts_on',
                'ck_examinations_year' => 'symbol_bs_year BETWEEN 1000 AND 9999',
                'ck_examinations_revision' => 'revision >= 1',
                'ck_examinations_status' => "status IN ('Draft','Scheduled','In Progress','Marks Entry','Processing','Completed','Archived')",
            ],
            'exam_classes' => [
                'ck_exam_classes_versions' => 'configuration_revision >= 1 AND roster_revision >= 1 AND source_revision >= 1 AND grant_epoch >= 1',
                'ck_exam_classes_confirmation_pair' => '(roster_confirmed_by IS NULL) = (roster_confirmed_at IS NULL)',
                // Replace this transitional guard atomically with fk_exam_classes_5 when publications exists.
                'ck_exam_classes_publication_pending' => 'current_publication_id IS NULL',
            ],
        ];
        foreach ($checks as $table => $predicates) {
            foreach ($predicates as $name => $predicate) {
                $db->statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` CHECK ({$predicate})");
            }
        }
        $db->unprepared("CREATE TRIGGER trg_examinations_identity BEFORE UPDATE ON examinations FOR EACH ROW
            BEGIN
                IF NOT (NEW.id <=> OLD.id) OR NOT (NEW.code <=> OLD.code) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Examination identity is immutable';
                END IF;
                IF OLD.symbol_year_locked_at IS NOT NULL AND
                    (NOT (NEW.symbol_year_locked_at <=> OLD.symbol_year_locked_at) OR NEW.symbol_bs_year <> OLD.symbol_bs_year) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Examination symbol year lock is permanent';
                END IF;
            END");
        $db->unprepared("CREATE TRIGGER trg_grading_policies_referenced BEFORE UPDATE ON grading_policies FOR EACH ROW
            BEGIN
                IF EXISTS (SELECT 1 FROM exam_classes WHERE grading_policy_id=OLD.id) AND
                    (NOT (NEW.id <=> OLD.id) OR NOT (CAST(NEW.name AS BINARY) <=> CAST(OLD.name AS BINARY)) OR NEW.version <> OLD.version
                    OR NOT (NEW.policy_contract <=> OLD.policy_contract) OR NOT (CAST(NEW.rounding_mode AS BINARY) <=> CAST(OLD.rounding_mode AS BINARY))
                    OR NEW.display_places <> OLD.display_places OR NOT (NEW.approved_by <=> OLD.approved_by)
                    OR NOT (NEW.approved_at <=> OLD.approved_at)) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Referenced grading policy content is immutable';
                END IF;
            END");
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        foreach (self::TABLES as $table) {
            if ($db->table($table)->exists()) {
                throw new RuntimeException("Rollback refused: {$table} contains examination data.");
            }
        }
        $db->unprepared('DROP TRIGGER trg_grading_policies_referenced');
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
