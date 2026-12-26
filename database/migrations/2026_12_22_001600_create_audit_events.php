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
        if ($schema->hasTable('audit_events')) {
            throw new RuntimeException('audit_events already exists; review migration state.');
        }
        $schema->create('audit_events', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_kind', 10);
            $table->string('action', 80);
            $table->string('entity_type', 80);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->char('correlation_id', 36)->collation('utf8mb4_bin')->index();
            $table->string('reason', 1000)->nullable();
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->dateTime('occurred_at', 6)->useCurrent();
            $this->timestamps($table);
            $table->index(['entity_type', 'entity_id', 'occurred_at']);
            $table->index(['actor_id', 'occurred_at']);
            $table->foreign('actor_id', 'fk_audit_events_1')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $db->statement("ALTER TABLE audit_events ADD CONSTRAINT ck_audit_events_actor_kind CHECK (actor_kind IN ('Staff','System'))");
        $db->statement("ALTER TABLE audit_events ADD CONSTRAINT ck_audit_events_staff_actor CHECK (actor_kind<>'Staff' OR actor_id IS NOT NULL)");
        $db->unprepared("CREATE TRIGGER trg_audit_events_no_update BEFORE UPDATE ON audit_events FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Academic audit events are append-only'");
        $db->unprepared("CREATE TRIGGER trg_audit_events_no_delete BEFORE DELETE ON audit_events FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Academic audit events are append-only'");
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->table('audit_events')->exists()) {
            throw new RuntimeException('Rollback refused: audit_events contains academic history.');
        }
        Schema::connection($db->getName())->drop('audit_events');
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
