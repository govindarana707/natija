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
        $schema = Schema::connection($db->getName());
        if ($schema->hasTable('publications')) {
            throw new RuntimeException('publications already exists; review migration state before DDL.');
        }
        $schema->create('publications', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('exam_class_id');
            $table->unsignedBigInteger('result_run_id')->unique('uq_publications_1');
            $table->unsignedBigInteger('supersedes_publication_id')->nullable();
            $table->unsignedBigInteger('published_by');
            $table->dateTime('published_at', 6);
            $table->string('reason', 1000);
            $table->string('template_version', 40);
            $this->timestamps($table);
            $table->unique(['id', 'exam_class_id'], 'uq_publications_2');
            $table->index(['exam_class_id', 'published_at']);
            $table->foreign(['result_run_id', 'exam_class_id'], 'fk_publications_1')->references(['id', 'exam_class_id'])->on('result_runs')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['supersedes_publication_id', 'exam_class_id'], 'fk_publications_2')->references(['id', 'exam_class_id'])->on('publications')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('published_by', 'fk_publications_3')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $db->statement('ALTER TABLE publications ADD CONSTRAINT ck_publications_reason CHECK (CHAR_LENGTH(TRIM(reason))>0)');
        // The declared publication target UQ now exists; never allow an unscoped pointer.
        $db->statement('ALTER TABLE exam_classes
            ADD CONSTRAINT fk_exam_classes_5 FOREIGN KEY (current_publication_id,id)
                REFERENCES publications(id,exam_class_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
            DROP CHECK ck_exam_classes_publication_pending');
        $db->unprepared("CREATE TRIGGER trg_publications_reference BEFORE INSERT ON publications FOR EACH ROW
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM result_runs WHERE id=NEW.result_run_id AND status='Complete'
                    AND verified_by IS NOT NULL AND verified_at IS NOT NULL AND verified_source_revision IS NOT NULL AND rank_ready=1) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Publication requires stored Complete verified rank-ready run flags';
                END IF;
                IF NEW.supersedes_publication_id IS NOT NULL AND NOT EXISTS
                    (SELECT 1 FROM publications WHERE id=NEW.supersedes_publication_id) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Superseded publication must already exist';
                END IF;
            END");
        $db->unprepared("CREATE TRIGGER trg_publications_no_update BEFORE UPDATE ON publications FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Publication history is immutable'");
        $db->unprepared("CREATE TRIGGER trg_publications_no_delete BEFORE DELETE ON publications FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Publication history is immutable'");
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = Schema::connection($db->getName());
        if ($db->table('publications')->exists()) {
            throw new RuntimeException('Rollback refused: publications contains historical revisions.');
        }
        $db->statement('ALTER TABLE exam_classes DROP FOREIGN KEY fk_exam_classes_5,
            ADD CONSTRAINT ck_exam_classes_publication_pending CHECK (current_publication_id IS NULL)');
        // InnoDB may reuse the original current_publication_id index (its implicit PK extension).
        if ($schema->hasIndex('exam_classes', 'fk_exam_classes_5')) {
            $schema->table('exam_classes', fn (Blueprint $table) => $table->dropIndex('fk_exam_classes_5'));
        }
        $schema->drop('publications');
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
