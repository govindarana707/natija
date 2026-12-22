<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['roll_allocations', 'enrollments', 'enrollment_subject_choices'];

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = Schema::connection($db->getName());
        foreach (self::TABLES as $table) {
            if ($schema->hasTable($table)) {
                throw new RuntimeException("Academic table {$table} already exists; review migration state before DDL.");
            }
        }
        $schema->create('roll_allocations', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('cohort_id');
            $table->unsignedBigInteger('student_id');
            $table->string('roll_number', 4)->collation('utf8mb4_bin');
            $table->string('allocation_mode', 10);
            $table->unsignedBigInteger('allocated_by');
            $table->dateTime('allocated_at', 6);
            $this->timestamps($table);
            $table->unique(['cohort_id', 'roll_number'], 'uq_roll_allocations_1');
            $table->unique(['id', 'cohort_id', 'student_id'], 'uq_roll_allocations_2');
            $table->index(['student_id', 'cohort_id']);
            $table->foreign('cohort_id', 'fk_roll_allocations_1')->references('id')->on('cohorts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('student_id', 'fk_roll_allocations_2')->references('id')->on('students')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('allocated_by', 'fk_roll_allocations_3')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $schema->create('enrollments', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('session_id');
            $table->unsignedBigInteger('class_offering_id');
            $table->unsignedBigInteger('cohort_id');
            $table->unsignedBigInteger('roll_allocation_id')->nullable();
            $table->unsignedBigInteger('previous_enrollment_id')->nullable()->index();
            $table->string('change_kind', 12)->default('Entry');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('status', 15)->default('Pending');
            $table->unsignedBigInteger('active_student_id')->nullable()->storedAs("IF(status='Active',student_id,NULL)");
            $table->string('change_reason', 500);
            $table->unsignedBigInteger('confirmed_by');
            $table->dateTime('confirmed_at', 6);
            $table->unsignedBigInteger('revision')->default(1);
            $this->timestamps($table);
            $table->unique(['session_id', 'active_student_id'], 'uq_enrollments_1');
            $table->unique(['id', 'class_offering_id'], 'uq_enrollments_2');
            $table->unique(['id', 'class_offering_id', 'cohort_id'], 'uq_enrollments_3');
            $table->unique(['id', 'student_id', 'class_offering_id', 'cohort_id'], 'uq_enrollments_4');
            $table->index(['student_id', 'session_id']);
            $table->index(['cohort_id', 'status']);
            $table->foreign('student_id', 'fk_enrollments_1')->references('id')->on('students')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['class_offering_id', 'session_id'], 'fk_enrollments_2')->references(['id', 'session_id'])->on('class_offerings')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['cohort_id', 'class_offering_id'], 'fk_enrollments_3')->references(['id', 'class_offering_id'])->on('cohorts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['roll_allocation_id', 'cohort_id', 'student_id'], 'fk_enrollments_4')->references(['id', 'cohort_id', 'student_id'])->on('roll_allocations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('previous_enrollment_id', 'fk_enrollments_5')->references('id')->on('enrollments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('confirmed_by', 'fk_enrollments_6')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $schema->create('enrollment_subject_choices', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedBigInteger('class_offering_id');
            $table->unsignedBigInteger('subject_offering_id');
            $table->dateTime('selected_at', 6);
            $table->dateTime('ended_at', 6)->nullable();
            $table->unsignedTinyInteger('active_guard')->nullable()->storedAs('IF(ended_at IS NULL,1,NULL)');
            $table->unsignedBigInteger('selected_by');
            $this->timestamps($table);
            $table->unique(['enrollment_id', 'subject_offering_id', 'active_guard'], 'uq_enrollment_subject_choices_1');
            $table->foreign(['enrollment_id', 'class_offering_id'], 'fk_enrollment_subject_choices_1')->references(['id', 'class_offering_id'])->on('enrollments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['subject_offering_id', 'class_offering_id'], 'fk_enrollment_subject_choices_2')->references(['id', 'class_offering_id'])->on('subject_offerings')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('selected_by', 'fk_enrollment_subject_choices_3')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $checks = [
            'roll_allocations' => [
                'ck_roll_allocations_allocation_mode' => "allocation_mode IN ('Manual','Automatic')",
                'ck_roll_allocations_roll_format' => "REGEXP_LIKE(roll_number,'^[1-9][0-9]{0,3}$','c')",
            ],
            'enrollments' => [
                'ck_enrollments_change_kind' => "change_kind IN ('Entry','Transfer','Promotion','Repeat','Reentry')",
                'ck_enrollments_status' => "status IN ('Pending','Active','Transferred','Promoted','Repeated','Graduated','Withdrawn','Completed','Cancelled')",
                'ck_enrollments_dates' => 'ends_on IS NULL OR ends_on >= starts_on',
                'ck_enrollments_active_dates' => "status <> 'Active' OR ends_on IS NULL",
                'ck_enrollments_terminal_dates' => "status IN ('Pending','Active') OR ends_on IS NOT NULL",
                'ck_enrollments_revision' => 'revision >= 1',
                'ck_enrollments_reason' => 'CHAR_LENGTH(TRIM(change_reason)) > 0',
            ],
            'enrollment_subject_choices' => ['ck_enrollment_subject_choices_dates' => 'ended_at IS NULL OR ended_at >= selected_at'],
        ];
        foreach ($checks as $table => $predicates) {
            foreach ($predicates as $name => $predicate) {
                $db->statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` CHECK ({$predicate})");
            }
        }
        // IMM: even an unreferenced reservation cannot be reassigned or retired by deletion.
        $db->unprepared("CREATE TRIGGER trg_roll_allocations_identity BEFORE UPDATE ON roll_allocations FOR EACH ROW
            BEGIN
                IF NOT (NEW.id <=> OLD.id) OR NOT (NEW.cohort_id <=> OLD.cohort_id)
                    OR NOT (NEW.student_id <=> OLD.student_id) OR NOT (NEW.roll_number <=> OLD.roll_number) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Roll reservation identity is immutable';
                END IF;
            END");
        $db->unprepared("CREATE TRIGGER trg_roll_allocations_no_delete BEFORE DELETE ON roll_allocations FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Roll reservations cannot be deleted'");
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
