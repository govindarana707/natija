<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['marks_batches', 'marks_entries'];

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = Schema::connection($db->getName());
        foreach (self::TABLES as $table) {
            if ($schema->hasTable($table)) {
                throw new RuntimeException("Marks table {$table} already exists; review migration state before DDL.");
            }
        }
        $schema->create('marks_batches', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('exam_subject_id');
            $table->unsignedBigInteger('exam_class_id');
            $table->unsignedBigInteger('class_offering_id');
            $table->unsignedBigInteger('cohort_id');
            $table->string('status', 12)->default('Pending');
            $table->unsignedBigInteger('draft_revision')->default(1);
            $table->unsignedBigInteger('last_submission_no')->default(0);
            $table->unsignedBigInteger('current_submission_id')->nullable();
            $this->timestamps($table);
            $table->unique(['exam_subject_id', 'cohort_id'], 'uq_marks_batches_1');
            $table->unique(['id', 'exam_subject_id', 'cohort_id'], 'uq_marks_batches_2');
            $table->index(['exam_class_id', 'status']);
            $table->foreign(['exam_subject_id', 'exam_class_id', 'class_offering_id'], 'fk_marks_batches_1')->references(['id', 'exam_class_id', 'class_offering_id'])->on('exam_subjects')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['cohort_id', 'class_offering_id'], 'fk_marks_batches_2')->references(['id', 'class_offering_id'])->on('cohorts')->restrictOnDelete()->restrictOnUpdate();
        });
        $schema->create('marks_entries', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('batch_id')->index();
            $table->unsignedBigInteger('participant_subject_id')->unique('uq_marks_entries_1');
            $table->unsignedBigInteger('exam_subject_id');
            $table->unsignedBigInteger('cohort_id');
            $table->decimal('theory_mark', 8, 2)->nullable();
            $table->decimal('practical_mark', 8, 2)->nullable();
            $table->boolean('theory_absent')->default(false);
            $table->boolean('practical_absent')->default(false);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('created_assignment_id')->nullable();
            $table->unsignedBigInteger('last_modified_by');
            $table->unsignedBigInteger('revision')->default(1);
            $this->timestamps($table);
            $table->unique(['id', 'batch_id'], 'uq_marks_entries_2');
            $table->unique(['id', 'participant_subject_id', 'batch_id'], 'uq_marks_entries_3');
            $table->foreign(['batch_id', 'exam_subject_id', 'cohort_id'], 'fk_marks_entries_1')->references(['id', 'exam_subject_id', 'cohort_id'])->on('marks_batches')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['participant_subject_id', 'exam_subject_id', 'cohort_id'], 'fk_marks_entries_2')->references(['id', 'exam_subject_id', 'cohort_id'])->on('participant_subjects')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('created_by', 'fk_marks_entries_3')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('created_assignment_id', 'fk_marks_entries_4')->references('id')->on('teacher_assignments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('last_modified_by', 'fk_marks_entries_5')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $checks = [
            'marks_batches' => [
                'ck_marks_batches_status' => "status IN ('Pending','Draft','Submitted','Returned','Verified')",
                'ck_marks_batches_revision' => 'draft_revision >= 1',
                // Replaced atomically by fk_marks_batches_3 in 001000.
                'ck_marks_batches_submission_pending' => 'current_submission_id IS NULL',
            ],
            'marks_entries' => [
                'ck_marks_entries_theory_absent' => 'theory_absent IN (0,1)',
                'ck_marks_entries_practical_absent' => 'practical_absent IN (0,1)',
                'ck_marks_entries_theory_nonnegative' => 'theory_mark IS NULL OR theory_mark >= 0',
                'ck_marks_entries_theory_absence' => 'theory_absent=0 OR theory_mark IS NULL',
                'ck_marks_entries_practical_nonnegative' => 'practical_mark IS NULL OR practical_mark >= 0',
                'ck_marks_entries_practical_absence' => 'practical_absent=0 OR practical_mark IS NULL',
                'ck_marks_entries_revision' => 'revision >= 1',
            ],
        ];
        foreach ($checks as $table => $predicates) {
            foreach ($predicates as $name => $predicate) {
                $db->statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` CHECK ({$predicate})");
            }
        }
        $db->unprepared("CREATE TRIGGER trg_marks_entries_authorship BEFORE UPDATE ON marks_entries FOR EACH ROW
            BEGIN
                IF NEW.id <> OLD.id OR NEW.batch_id <> OLD.batch_id OR NEW.participant_subject_id <> OLD.participant_subject_id
                    OR NEW.exam_subject_id <> OLD.exam_subject_id OR NEW.cohort_id <> OLD.cohort_id
                    OR NEW.created_by <> OLD.created_by OR NOT (NEW.created_assignment_id <=> OLD.created_assignment_id)
                    OR NEW.created_at <> OLD.created_at THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Marks entry identity and original authorship are immutable';
                END IF;
            END");
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        foreach (self::TABLES as $table) {
            if ($db->table($table)->exists()) {
                throw new RuntimeException("Rollback refused: {$table} contains marks data.");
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
