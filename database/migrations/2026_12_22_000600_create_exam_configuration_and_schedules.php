<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['exam_subjects', 'exam_schedules'];

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = Schema::connection($db->getName());
        foreach (self::TABLES as $table) {
            if ($schema->hasTable($table)) {
                throw new RuntimeException("Examination table {$table} already exists; review migration state before DDL.");
            }
        }
        $schema->create('exam_subjects', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('exam_class_id');
            $table->unsignedBigInteger('class_offering_id');
            $table->unsignedBigInteger('subject_offering_id');
            $table->string('code_snapshot', 30);
            $table->string('name_snapshot', 150);
            $table->string('requirement_kind', 12);
            $table->decimal('credit_hours', 6, 2);
            $table->decimal('theory_max', 8, 2)->nullable();
            $table->decimal('theory_pass', 8, 2)->nullable();
            $table->decimal('practical_max', 8, 2)->nullable();
            $table->decimal('practical_pass', 8, 2)->nullable();
            $table->decimal('full_marks', 9, 2)->storedAs('COALESCE(theory_max,0)+COALESCE(practical_max,0)')->nullable(false);
            $table->unsignedBigInteger('revision')->default(1);
            $this->timestamps($table);
            $table->unique(['exam_class_id', 'subject_offering_id'], 'uq_exam_subjects_1');
            $table->unique(['id', 'exam_class_id', 'class_offering_id'], 'uq_exam_subjects_2');
            $table->foreign(['exam_class_id', 'class_offering_id'], 'fk_exam_subjects_1')->references(['id', 'class_offering_id'])->on('exam_classes')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['subject_offering_id', 'class_offering_id'], 'fk_exam_subjects_2')->references(['id', 'class_offering_id'])->on('subject_offerings')->restrictOnDelete()->restrictOnUpdate();
        });
        $schema->create('exam_schedules', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('exam_subject_id')->unique('uq_exam_schedules_1');
            $table->dateTime('starts_at', 6);
            $table->dateTime('ends_at', 6);
            $table->unsignedBigInteger('revision')->default(1);
            $table->string('location', 150)->nullable();
            $this->timestamps($table);
            $table->index(['starts_at', 'ends_at']);
            $table->foreign('exam_subject_id', 'fk_exam_schedules_1')->references('id')->on('exam_subjects')->restrictOnDelete()->restrictOnUpdate();
        });
        $checks = [
            'exam_subjects' => [
                'ck_exam_subjects_requirement_kind' => "requirement_kind IN ('Compulsory','Optional')",
                'ck_exam_subjects_credits_revision' => 'credit_hours > 0 AND revision >= 1',
                'ck_exam_subjects_has_component' => 'theory_max IS NOT NULL OR practical_max IS NOT NULL',
                'ck_exam_subjects_theory' => '(theory_max IS NULL AND theory_pass IS NULL) OR (theory_max IS NOT NULL AND theory_pass IS NOT NULL AND theory_max > 0 AND theory_pass BETWEEN 0 AND theory_max)',
                'ck_exam_subjects_practical' => '(practical_max IS NULL AND practical_pass IS NULL) OR (practical_max IS NOT NULL AND practical_pass IS NOT NULL AND practical_max > 0 AND practical_pass BETWEEN 0 AND practical_max)',
            ],
            'exam_schedules' => ['ck_exam_schedules_dates' => 'ends_at > starts_at AND revision >= 1'],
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
