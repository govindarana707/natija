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
        if ($schema->hasTable('marks_imports')) {
            throw new RuntimeException('marks_imports already exists; review migration state.');
        }
        $schema->create('marks_imports', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('batch_id');
            $table->unsignedBigInteger('requested_by');
            $table->char('request_key', 36)->collation('utf8mb4_bin');
            $table->string('template_version', 40);
            $table->unsignedBigInteger('expected_draft_revision');
            $table->unsignedBigInteger('expected_configuration_revision');
            $table->unsignedBigInteger('expected_roster_revision');
            $table->json('metadata_snapshot');
            $table->string('source_name');
            $table->binary('file_checksum', 32, true)->index();
            $table->unsignedInteger('size_bytes');
            $table->unsignedSmallInteger('row_count')->default(0);
            $table->string('private_path')->nullable();
            $table->string('validation_report_path')->nullable();
            $table->string('status', 12)->default('Uploaded');
            $table->json('outcome')->nullable();
            $table->dateTime('applied_at', 6)->nullable();
            $table->dateTime('delete_after', 6)->index();
            $table->dateTime('cleaned_at', 6)->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $this->timestamps($table);
            $table->unique(['requested_by', 'request_key'], 'uq_marks_imports_1');
            $table->index(['batch_id', 'status']);
            $table->foreign('batch_id', 'fk_marks_imports_1')->references('id')->on('marks_batches')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('requested_by', 'fk_marks_imports_2')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('cancelled_by', 'fk_marks_imports_3')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $checks = [
            'ck_marks_imports_limits' => 'size_bytes>0 AND size_bytes<=5000000 AND row_count<=1000',
            'ck_marks_imports_status' => "status IN ('Uploaded','Validated','Rejected','Applied','Expired','Cancelled')",
            'ck_marks_imports_cancelled' => "(status='Cancelled' AND cancelled_at IS NOT NULL AND applied_at IS NULL) OR (status<>'Cancelled' AND cancelled_at IS NULL)",
            'ck_marks_imports_applied' => "(status='Applied' AND applied_at IS NOT NULL AND cancelled_at IS NULL) OR (status<>'Applied' AND applied_at IS NULL)",
            'ck_marks_imports_cleanup' => 'delete_after<=DATE_ADD(created_at,INTERVAL 24 HOUR) AND delete_after>=created_at',
            'ck_marks_imports_versions' => 'expected_draft_revision>=1 AND expected_configuration_revision>=1 AND expected_roster_revision>=1',
            'ck_marks_imports_cancel_actor_pair' => '(cancelled_by IS NULL) = (cancelled_at IS NULL)',
        ];
        foreach ($checks as $name => $predicate) {
            $db->statement("ALTER TABLE marks_imports ADD CONSTRAINT `{$name}` CHECK ({$predicate})");
        }
        $db->unprepared("CREATE TRIGGER trg_marks_imports_history BEFORE UPDATE ON marks_imports FOR EACH ROW
            BEGIN
                IF NEW.id<>OLD.id OR NEW.batch_id<>OLD.batch_id OR NEW.requested_by<>OLD.requested_by
                    OR NOT (NEW.request_key <=> OLD.request_key) OR NOT (CAST(NEW.template_version AS BINARY) <=> CAST(OLD.template_version AS BINARY))
                    OR NEW.expected_draft_revision<>OLD.expected_draft_revision OR NEW.expected_configuration_revision<>OLD.expected_configuration_revision
                    OR NEW.expected_roster_revision<>OLD.expected_roster_revision OR NOT (NEW.metadata_snapshot <=> OLD.metadata_snapshot)
                    OR NOT (CAST(NEW.source_name AS BINARY) <=> CAST(OLD.source_name AS BINARY)) OR NOT (NEW.file_checksum <=> OLD.file_checksum)
                    OR NEW.size_bytes<>OLD.size_bytes OR NEW.created_at<>OLD.created_at THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Import source identity and revision metadata are immutable';
                END IF;
                IF OLD.status IN ('Cancelled','Applied') AND NOT (CAST(NEW.status AS BINARY) <=> CAST(OLD.status AS BINARY)) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cancelled and Applied imports are terminal';
                END IF;
                IF NEW.status='Cancelled' AND OLD.status NOT IN ('Uploaded','Validated','Cancelled') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only unapplied Uploaded or Validated imports may be cancelled';
                END IF;
                IF OLD.status='Cancelled' AND (NOT (NEW.cancelled_by <=> OLD.cancelled_by) OR NOT (NEW.cancelled_at <=> OLD.cancelled_at)
                    OR NOT (CAST(NEW.cancel_reason AS BINARY) <=> CAST(OLD.cancel_reason AS BINARY))) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Import cancellation history is immutable';
                END IF;
                IF OLD.applied_at IS NOT NULL AND NOT (NEW.applied_at <=> OLD.applied_at) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Import application history is immutable';
                END IF;
            END");
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->table('marks_imports')->exists()) {
            throw new RuntimeException('Rollback refused: marks_imports contains import history.');
        }
        Schema::connection($db->getName())->drop('marks_imports');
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
