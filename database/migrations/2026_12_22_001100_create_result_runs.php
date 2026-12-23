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
        if ($schema->hasTable('result_runs')) {
            throw new RuntimeException('result_runs already exists; review migration state before DDL.');
        }
        $schema->create('result_runs', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('exam_class_id');
            $table->unsignedBigInteger('run_no');
            $table->unsignedBigInteger('source_revision');
            $table->unsignedBigInteger('configuration_revision');
            $table->unsignedBigInteger('roster_revision');
            $table->unsignedBigInteger('grading_policy_id');
            $table->string('calculation_version', 40);
            $table->char('request_key', 36)->collation('utf8mb4_bin')->unique('uq_result_runs_3');
            $table->string('status', 12)->default('Running');
            $table->json('school_snapshot');
            $table->json('policy_snapshot');
            $table->json('input_manifest');
            $table->unsignedBigInteger('processed_by');
            $table->dateTime('processed_at', 6)->nullable();
            $table->boolean('rank_ready')->default(false);
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->dateTime('verified_at', 6)->nullable();
            $table->unsignedBigInteger('verified_source_revision')->nullable();
            $table->string('failure_code', 100)->nullable();
            $this->timestamps($table);
            $table->unique(['exam_class_id', 'run_no'], 'uq_result_runs_1');
            $table->unique(['exam_class_id', 'source_revision', 'grading_policy_id', 'calculation_version'], 'uq_result_runs_2');
            $table->unique(['id', 'exam_class_id'], 'uq_result_runs_4');
            $table->index(['exam_class_id', 'status']);
            $table->foreign('exam_class_id', 'fk_result_runs_1')->references('id')->on('exam_classes')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('grading_policy_id', 'fk_result_runs_2')->references('id')->on('grading_policies')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('processed_by', 'fk_result_runs_3')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('verified_by', 'fk_result_runs_4')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $checks = [
            'ck_result_runs_rank_ready' => 'rank_ready IN (0,1)',
            'ck_result_runs_status' => "status IN ('Running','Complete','Failed')",
            'ck_result_runs_versions' => 'run_no>=1 AND source_revision>=1 AND configuration_revision>=1 AND roster_revision>=1',
            'ck_result_runs_verification' => "(verified_at IS NULL AND verified_source_revision IS NULL) OR (verified_at IS NOT NULL AND verified_source_revision IS NOT NULL AND status='Complete')",
            'ck_result_runs_verification_actor' => '(verified_by IS NULL) = (verified_at IS NULL)',
            'ck_result_runs_verified_source' => 'verified_source_revision IS NULL OR verified_source_revision=source_revision',
        ];
        foreach ($checks as $name => $predicate) {
            $db->statement("ALTER TABLE result_runs ADD CONSTRAINT `{$name}` CHECK ({$predicate})");
        }
        $db->unprepared("CREATE TRIGGER trg_result_runs_history BEFORE UPDATE ON result_runs FOR EACH ROW
            BEGIN
                IF NEW.id <> OLD.id OR NEW.exam_class_id <> OLD.exam_class_id OR NEW.run_no <> OLD.run_no
                    OR NEW.source_revision <> OLD.source_revision OR NEW.configuration_revision <> OLD.configuration_revision
                    OR NEW.roster_revision <> OLD.roster_revision OR NEW.grading_policy_id <> OLD.grading_policy_id
                    OR NOT (CAST(NEW.calculation_version AS BINARY) <=> CAST(OLD.calculation_version AS BINARY))
                    OR NOT (NEW.request_key <=> OLD.request_key) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Result run revision identity is immutable';
                END IF;
                IF OLD.status='Complete' AND (NOT (CAST(NEW.status AS BINARY) <=> CAST(OLD.status AS BINARY))
                    OR NOT (NEW.school_snapshot <=> OLD.school_snapshot) OR NOT (NEW.policy_snapshot <=> OLD.policy_snapshot)
                    OR NOT (NEW.input_manifest <=> OLD.input_manifest) OR NEW.processed_by <> OLD.processed_by
                    OR NOT (NEW.processed_at <=> OLD.processed_at) OR NEW.rank_ready <> OLD.rank_ready
                    OR NOT (CAST(NEW.failure_code AS BINARY) <=> CAST(OLD.failure_code AS BINARY)) OR NEW.created_at <> OLD.created_at) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Complete result run content is immutable';
                END IF;
                IF OLD.verified_at IS NOT NULL AND (NOT (NEW.verified_by <=> OLD.verified_by)
                    OR NOT (NEW.verified_at <=> OLD.verified_at) OR NOT (NEW.verified_source_revision <=> OLD.verified_source_revision)) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Result verification can only be recorded once';
                END IF;
            END");
        $db->unprepared("CREATE TRIGGER trg_result_runs_no_delete BEFORE DELETE ON result_runs FOR EACH ROW
            BEGIN
                IF OLD.status='Complete' OR OLD.verified_at IS NOT NULL THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Sealed result runs cannot be deleted';
                END IF;
            END");
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->table('result_runs')->exists()) {
            throw new RuntimeException('Rollback refused: result_runs contains historical data.');
        }
        Schema::connection($db->getName())->drop('result_runs');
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
