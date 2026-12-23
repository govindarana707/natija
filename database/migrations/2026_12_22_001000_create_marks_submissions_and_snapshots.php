<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['marks_submissions', 'submitted_marks'];

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = Schema::connection($db->getName());
        foreach (self::TABLES as $table) {
            if ($schema->hasTable($table)) {
                throw new RuntimeException("Marks table {$table} already exists; review migration state before DDL.");
            }
        }
        $schema->create('marks_submissions', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('batch_id');
            $table->unsignedBigInteger('submission_no');
            $table->unsignedBigInteger('draft_revision');
            $table->string('status', 12)->default('Submitted');
            $table->unsignedBigInteger('submitted_by');
            $table->dateTime('submitted_at', 6);
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at', 6)->nullable();
            $table->string('review_reason', 1000)->nullable();
            $this->timestamps($table);
            $table->unique(['batch_id', 'submission_no'], 'uq_marks_submissions_1');
            $table->unique(['batch_id', 'draft_revision'], 'uq_marks_submissions_2');
            $table->unique(['id', 'batch_id'], 'uq_marks_submissions_3');
            $table->index(['batch_id', 'status']);
            $table->foreign('batch_id', 'fk_marks_submissions_1')->references('id')->on('marks_batches')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('submitted_by', 'fk_marks_submissions_2')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('reviewed_by', 'fk_marks_submissions_3')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $schema->create('submitted_marks', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('submission_id');
            $table->unsignedBigInteger('batch_id');
            $table->unsignedBigInteger('marks_entry_id');
            $table->unsignedBigInteger('participant_subject_id')->index();
            $table->decimal('theory_mark', 8, 2)->nullable();
            $table->decimal('practical_mark', 8, 2)->nullable();
            $table->boolean('theory_absent')->default(false);
            $table->boolean('practical_absent')->default(false);
            $table->unsignedBigInteger('author_id');
            $table->unsignedBigInteger('last_editor_id');
            $this->timestamps($table);
            $table->unique(['submission_id', 'marks_entry_id'], 'uq_submitted_marks_1');
            $table->unique(['id', 'participant_subject_id'], 'uq_submitted_marks_2');
            $table->foreign(['submission_id', 'batch_id'], 'fk_submitted_marks_1')->references(['id', 'batch_id'])->on('marks_submissions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['marks_entry_id', 'participant_subject_id', 'batch_id'], 'fk_submitted_marks_2')->references(['id', 'participant_subject_id', 'batch_id'])->on('marks_entries')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('author_id', 'fk_submitted_marks_3')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('last_editor_id', 'fk_submitted_marks_4')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $checks = [
            'marks_submissions' => [
                'ck_marks_submissions_status' => "status IN ('Submitted','Returned','Verified')",
                'ck_marks_submissions_versions' => 'submission_no >= 1 AND draft_revision >= 1',
                'ck_marks_submissions_review' => "((status='Submitted' AND reviewed_at IS NULL) OR (status IN ('Returned','Verified') AND reviewed_at IS NOT NULL)) AND (status <> 'Returned' OR (review_reason IS NOT NULL AND CHAR_LENGTH(TRIM(review_reason)) > 0))",
                'ck_marks_submissions_review_pair' => '(reviewed_by IS NULL) = (reviewed_at IS NULL)',
            ],
            'submitted_marks' => [
                'ck_submitted_marks_theory_absent' => 'theory_absent IN (0,1)',
                'ck_submitted_marks_practical_absent' => 'practical_absent IN (0,1)',
                'ck_submitted_marks_theory_nonnegative' => 'theory_mark IS NULL OR theory_mark >= 0',
                'ck_submitted_marks_theory_absence' => 'theory_absent=0 OR theory_mark IS NULL',
                'ck_submitted_marks_practical_nonnegative' => 'practical_mark IS NULL OR practical_mark >= 0',
                'ck_submitted_marks_practical_absence' => 'practical_absent=0 OR practical_mark IS NULL',
            ],
        ];
        foreach ($checks as $table => $predicates) {
            foreach ($predicates as $name => $predicate) {
                $db->statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` CHECK ({$predicate})");
            }
        }
        // The target UQ exists now. No window permits an unconstrained non-NULL pointer.
        $db->statement('ALTER TABLE marks_batches
            ADD CONSTRAINT fk_marks_batches_3 FOREIGN KEY (current_submission_id,id)
                REFERENCES marks_submissions(id,batch_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
            DROP CHECK ck_marks_batches_submission_pending');
        $db->unprepared("CREATE TRIGGER trg_marks_submissions_history BEFORE UPDATE ON marks_submissions FOR EACH ROW
            BEGIN
                IF NEW.id <> OLD.id OR NEW.batch_id <> OLD.batch_id OR NEW.submission_no <> OLD.submission_no
                    OR NEW.draft_revision <> OLD.draft_revision OR NEW.submitted_by <> OLD.submitted_by
                    OR NEW.submitted_at <> OLD.submitted_at OR NEW.created_at <> OLD.created_at THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Submission identity and source revision are immutable';
                END IF;
                IF NOT (CAST(NEW.status AS BINARY) <=> CAST(OLD.status AS BINARY))
                    OR NOT (NEW.reviewed_by <=> OLD.reviewed_by) OR NOT (NEW.reviewed_at <=> OLD.reviewed_at)
                    OR NOT (CAST(NEW.review_reason AS BINARY) <=> CAST(OLD.review_reason AS BINARY)) THEN
                    IF NOT (OLD.status='Submitted' AND NEW.status IN ('Returned','Verified')) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Submission review may transition only once';
                    END IF;
                END IF;
            END");
        $db->unprepared("CREATE TRIGGER trg_marks_submissions_no_delete BEFORE DELETE ON marks_submissions FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Submission history cannot be deleted'");
        $db->unprepared("CREATE TRIGGER trg_submitted_marks_no_update BEFORE UPDATE ON submitted_marks FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Submitted marks snapshots are immutable'");
        $db->unprepared("CREATE TRIGGER trg_submitted_marks_no_delete BEFORE DELETE ON submitted_marks FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Submitted marks snapshots are immutable'");
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        foreach (self::TABLES as $table) {
            if ($db->table($table)->exists()) {
                throw new RuntimeException("Rollback refused: {$table} contains submission history.");
            }
        }
        $db->statement('ALTER TABLE marks_batches
            DROP FOREIGN KEY fk_marks_batches_3, DROP INDEX fk_marks_batches_3,
            ADD CONSTRAINT ck_marks_batches_submission_pending CHECK (current_submission_id IS NULL)');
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
