<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['class_offerings', 'cohorts', 'subjects', 'subject_offerings'];

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = Schema::connection($db->getName());
        foreach (self::TABLES as $table) {
            if ($schema->hasTable($table)) {
                throw new RuntimeException("Academic table {$table} already exists; review migration state before DDL.");
            }
        }
        $schema->create('class_offerings', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('session_id');
            $table->unsignedBigInteger('class_id');
            $table->string('status', 12)->default('Active');
            $table->string('section_mode', 12)->collation('utf8mb4_bin')->default('Sectionless');
            $this->timestamps($table);
            $table->unique(['session_id', 'class_id'], 'uq_class_offerings_1');
            $table->unique(['id', 'session_id'], 'uq_class_offerings_2');
            $table->unique(['id', 'section_mode'], 'uq_class_offerings_3');
            $table->index(['class_id', 'session_id']);
            $table->foreign('session_id', 'fk_class_offerings_1')->references('id')->on('academic_sessions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('class_id', 'fk_class_offerings_2')->references('id')->on('classes')->restrictOnDelete()->restrictOnUpdate();
        });
        $schema->create('cohorts', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('class_offering_id');
            $table->unsignedBigInteger('section_id')->nullable()->index();
            $table->unsignedBigInteger('section_key')->storedAs('COALESCE(section_id,0)')->nullable(false);
            $table->string('status', 12)->default('Active');
            $table->unsignedBigInteger('active_offering_id')->nullable()->storedAs("IF(status='Active',class_offering_id,NULL)");
            $table->string('active_mode', 12)->collation('utf8mb4_bin')->nullable()->storedAs("IF(status='Active',IF(section_id IS NULL,'Sectionless','Sectioned'),NULL)");
            $this->timestamps($table);
            $table->unique(['class_offering_id', 'section_key'], 'uq_cohorts_1');
            $table->unique(['id', 'class_offering_id'], 'uq_cohorts_2');
            $table->foreign('class_offering_id', 'fk_cohorts_1')->references('id')->on('class_offerings')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('section_id', 'fk_cohorts_2')->references('id')->on('sections')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['active_offering_id', 'active_mode'], 'fk_cohorts_3')->references(['id', 'section_mode'])->on('class_offerings')->restrictOnDelete()->restrictOnUpdate();
        });
        $schema->create('subjects', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->string('code', 30)->collation('utf8mb4_bin')->unique('uq_subjects_1');
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
        });
        $schema->create('subject_offerings', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('class_offering_id');
            $table->unsignedBigInteger('subject_id')->index();
            $table->string('requirement_kind', 12);
            $table->decimal('credit_hours', 6, 2);
            $table->boolean('is_active')->default(true);
            $this->timestamps($table);
            $table->unique(['class_offering_id', 'subject_id'], 'uq_subject_offerings_1');
            $table->unique(['id', 'class_offering_id'], 'uq_subject_offerings_2');
            $table->foreign('class_offering_id', 'fk_subject_offerings_1')->references('id')->on('class_offerings')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('subject_id', 'fk_subject_offerings_2')->references('id')->on('subjects')->restrictOnDelete()->restrictOnUpdate();
        });
        $checks = [
            'class_offerings' => [
                'ck_class_offerings_status' => "status IN ('Active','Closed')",
                'ck_class_offerings_section_mode' => "section_mode IN ('Sectionless','Sectioned')",
            ],
            'cohorts' => ['ck_cohorts_status' => "status IN ('Active','Closed')"],
            'subjects' => [
                'ck_subjects_is_active' => 'is_active IN (0,1)',
                'ck_subjects_canonical' => 'CHAR_LENGTH(TRIM(code)) > 0 AND CHAR_LENGTH(code)=CHAR_LENGTH(TRIM(code)) AND code = UPPER(code) COLLATE utf8mb4_bin',
            ],
            'subject_offerings' => [
                'ck_subject_offerings_requirement_kind' => "requirement_kind IN ('Compulsory','Optional')",
                'ck_subject_offerings_credits' => 'credit_hours > 0',
                'ck_subject_offerings_is_active' => 'is_active IN (0,1)',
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
