<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['teacher_assignments', 'identifier_sequences'];

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = Schema::connection($db->getName());
        foreach (self::TABLES as $table) {
            if ($schema->hasTable($table)) {
                throw new RuntimeException("Academic table {$table} already exists; review migration state before DDL.");
            }
        }
        $schema->create('teacher_assignments', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('teacher_id');
            $table->unsignedBigInteger('class_offering_id');
            $table->unsignedBigInteger('cohort_id');
            $table->unsignedBigInteger('subject_offering_id');
            $table->dateTime('starts_at', 6);
            $table->dateTime('ends_at', 6)->nullable();
            $table->string('status', 12)->default('Planned');
            $table->unsignedTinyInteger('active_guard')->nullable()->storedAs("IF(status='Active',1,NULL)");
            $table->string('reason', 500);
            $table->unsignedBigInteger('assigned_by');
            $this->timestamps($table);
            $table->unique(['cohort_id', 'subject_offering_id', 'active_guard'], 'uq_teacher_assignments_1');
            $table->index(['teacher_id', 'status']);
            $table->index(['cohort_id', 'subject_offering_id', 'starts_at', 'ends_at'], 'teacher_assignments_scope_dates_index');
            $table->foreign('teacher_id', 'fk_teacher_assignments_1')->references('id')->on('teachers')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['cohort_id', 'class_offering_id'], 'fk_teacher_assignments_2')->references(['id', 'class_offering_id'])->on('cohorts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['subject_offering_id', 'class_offering_id'], 'fk_teacher_assignments_3')->references(['id', 'class_offering_id'])->on('subject_offerings')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('assigned_by', 'fk_teacher_assignments_4')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $schema->create('identifier_sequences', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->string('kind', 15);
            $table->string('scope_key', 80)->collation('utf8mb4_bin');
            $table->unsignedBigInteger('next_number')->default(1);
            $this->timestamps($table);
            $table->unique(['kind', 'scope_key'], 'uq_identifier_sequences_1');
        });
        $checks = [
            'teacher_assignments' => [
                'ck_teacher_assignments_status' => "status IN ('Planned','Active','Ended','Cancelled')",
                'ck_teacher_assignments_dates' => 'ends_at IS NULL OR ends_at > starts_at',
                'ck_teacher_assignments_reason' => 'CHAR_LENGTH(TRIM(reason)) > 0',
            ],
            'identifier_sequences' => [
                'ck_identifier_sequences_kind' => "kind IN ('Student','Teacher','Examination','Symbol','Roll')",
                'ck_identifier_sequences_positive' => 'next_number >= 1',
            ],
        ];
        foreach ($checks as $table => $predicates) {
            foreach ($predicates as $name => $predicate) {
                $db->statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` CHECK ({$predicate})");
            }
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        foreach (self::TABLES as $table) {
            if ($db->table($table)->exists()) {
                throw new RuntimeException("Rollback refused: {$table} contains academic data.");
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
