<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['progression_policies', 'year_end_plans'] as $name) {
            Schema::create($name, function (Blueprint $t) use ($name) {
                $t->engine('InnoDB');
                $t->charset('utf8mb4');
                $t->collation('utf8mb4_0900_ai_ci');
                $t->id();
                if ($name === 'year_end_plans') {
                    $t->unsignedBigInteger('class_offering_id')->index('ix_year_end_plans_offering');
                    $t->unique(['id', 'class_offering_id'], 'uq_year_end_plans_scope');
                    $t->foreign('class_offering_id', 'fk_year_end_plans_offering')->references('id')->on('class_offerings')->restrictOnDelete()->restrictOnUpdate();
                }
                $t->unsignedBigInteger('approved_by')->nullable()->index('ix_'.$name.'_approver');
                $t->dateTime('approved_at', 6)->nullable();
                $t->dateTime('created_at', 6)->useCurrent();
                $t->foreign('approved_by', 'fk_'.$name.'_approver')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            });
            DB::statement("ALTER TABLE $name ADD CONSTRAINT ck_{$name}_approval CHECK ((approved_by IS NULL)=(approved_at IS NULL)), ADD CONSTRAINT ck_{$name}_time CHECK (approved_at IS NULL OR approved_at>=created_at)");
        }
        Schema::create('class_progression_rules', function (Blueprint $t) {
            $t->engine('InnoDB');
            $t->charset('utf8mb4');
            $t->collation('utf8mb4_0900_ai_ci');
            $t->id();
            $t->unsignedBigInteger('progression_policy_id');
            $t->unsignedBigInteger('class_id');
            $t->unsignedBigInteger('next_class_id')->nullable();
            $t->unsignedTinyInteger('is_final_class');
            $t->unique(['progression_policy_id', 'class_id'], 'uq_class_progression_rules_scope');
            $t->index('class_id', 'ix_class_progression_rules_class');
            $t->index('next_class_id', 'ix_class_progression_rules_next');
            $t->index(['progression_policy_id', 'next_class_id'], 'ix_class_progression_rules_successor');
            $t->foreign('progression_policy_id', 'fk_class_progression_rules_policy')->references('id')->on('progression_policies')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign('class_id', 'fk_class_progression_rules_class')->references('id')->on('classes')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign('next_class_id', 'fk_class_progression_rules_next')->references('id')->on('classes')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['progression_policy_id', 'next_class_id'], 'fk_class_progression_rules_successor')->references(['progression_policy_id', 'class_id'])->on('class_progression_rules')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE class_progression_rules ADD CONSTRAINT ck_class_progression_rules_final CHECK (is_final_class IN (0,1)), ADD CONSTRAINT ck_class_progression_rules_target CHECK ((is_final_class=1 AND next_class_id IS NULL) OR (is_final_class=0 AND next_class_id IS NOT NULL)), ADD CONSTRAINT ck_class_progression_rules_self CHECK (next_class_id IS NULL OR next_class_id<>class_id)');
        Schema::create('year_end_plan_exams', function (Blueprint $t) {
            $t->engine('InnoDB');
            $t->charset('utf8mb4');
            $t->collation('utf8mb4_0900_ai_ci');
            $t->id();
            $t->unsignedBigInteger('year_end_plan_id');
            $t->unsignedBigInteger('class_offering_id');
            $t->unsignedBigInteger('exam_class_id');
            $t->unsignedTinyInteger('is_final');
            $t->unsignedBigInteger('final_plan_id')->nullable()->storedAs('CASE WHEN is_final=1 THEN year_end_plan_id ELSE NULL END');
            $t->unique(['year_end_plan_id', 'exam_class_id'], 'uq_year_end_plan_exams_member');
            $t->unique('final_plan_id', 'uq_year_end_plan_exams_final');
            $t->index(['year_end_plan_id', 'class_offering_id'], 'ix_year_end_plan_exams_plan');
            $t->index(['exam_class_id', 'class_offering_id'], 'ix_year_end_plan_exams_scope');
            $t->foreign(['year_end_plan_id', 'class_offering_id'], 'fk_year_end_plan_exams_plan')->references(['id', 'class_offering_id'])->on('year_end_plans')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['exam_class_id', 'class_offering_id'], 'fk_year_end_plan_exams_scope')->references(['id', 'class_offering_id'])->on('exam_classes')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE year_end_plan_exams ADD CONSTRAINT ck_year_end_plan_exams_final CHECK (is_final IN (0,1))');
        Schema::table('class_offerings', function (Blueprint $t) {
            $t->unsignedBigInteger('progression_policy_id')->nullable();
            $t->unsignedBigInteger('year_end_plan_id')->nullable();
            $t->unsignedBigInteger('lifecycle_configuration_revision')->default(1);
            $t->index(['progression_policy_id', 'class_id'], 'ix_class_offerings_progression');
            $t->index(['year_end_plan_id', 'id'], 'ix_class_offerings_year_end');
            $t->foreign(['progression_policy_id', 'class_id'], 'fk_class_offerings_progression')->references(['progression_policy_id', 'class_id'])->on('class_progression_rules')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['year_end_plan_id', 'id'], 'fk_class_offerings_year_end')->references(['id', 'class_offering_id'])->on('year_end_plans')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE class_offerings ADD CONSTRAINT ck_class_offerings_lifecycle_revision CHECK (lifecycle_configuration_revision>=1)');
        foreach (['progression_policies' => 'class_progression_rules', 'year_end_plans' => 'year_end_plan_exams'] as $header => $child) {
            $parent = $header === 'progression_policies' ? 'progression_policy_id' : 'year_end_plan_id';
            DB::unprepared("CREATE TRIGGER trg_{$header}_insert BEFORE INSERT ON $header FOR EACH ROW BEGIN IF NEW.approved_by IS NOT NULL OR NEW.approved_at IS NOT NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Construct configuration before sealing'; END IF; END");
            $scope = $header === 'year_end_plans' ? ' OR NEW.class_offering_id<>OLD.class_offering_id' : '';
            $count = $header === 'year_end_plans' ? "IF (SELECT COALESCE(SUM(is_final),0) FROM year_end_plan_exams WHERE year_end_plan_id=OLD.id)<>1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Exactly one final examination is required'; END IF;" : '';
            DB::unprepared("CREATE TRIGGER trg_{$header}_seal BEFORE UPDATE ON $header FOR EACH ROW BEGIN IF OLD.approved_at IS NOT NULL OR NEW.approved_at IS NULL OR NEW.approved_by IS NULL OR NEW.id<>OLD.id OR NEW.created_at<>OLD.created_at$scope THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Configuration version is immutable'; END IF; $count END");
            DB::unprepared("CREATE TRIGGER trg_{$header}_no_delete BEFORE DELETE ON $header FOR EACH ROW BEGIN IF OLD.approved_at IS NOT NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Approved configuration is permanent'; END IF; END");
            foreach (['INSERT' => 'NEW', 'UPDATE' => 'NEW', 'DELETE' => 'OLD'] as $event => $row) {
                $move = $event === 'UPDATE' ? "IF NEW.$parent<>OLD.$parent THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Configuration parent is immutable'; END IF;" : '';
                $suffix = strtolower($event);
                DB::unprepared("CREATE TRIGGER trg_{$child}_$suffix BEFORE $event ON $child FOR EACH ROW BEGIN DECLARE sealed DATETIME(6); SELECT approved_at INTO sealed FROM $header WHERE id=$row.$parent FOR UPDATE; IF sealed IS NOT NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Approved configuration membership is immutable'; END IF; $move END");
            }
        }
        $bindings = "IF NEW.progression_policy_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM progression_policies WHERE id=NEW.progression_policy_id AND approved_at IS NOT NULL) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Unapproved progression'; END IF; IF NEW.year_end_plan_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM year_end_plans WHERE id=NEW.year_end_plan_id AND approved_at IS NOT NULL) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Unapproved year end plan'; END IF;";
        DB::unprepared("CREATE TRIGGER trg_class_offerings_lifecycle_insert BEFORE INSERT ON class_offerings FOR EACH ROW BEGIN $bindings END");
        DB::unprepared("CREATE TRIGGER trg_class_offerings_lifecycle_bindings BEFORE UPDATE ON class_offerings FOR EACH ROW BEGIN $bindings IF NOT(NEW.progression_policy_id<=>OLD.progression_policy_id) OR NOT(NEW.year_end_plan_id<=>OLD.year_end_plan_id) THEN IF NEW.lifecycle_configuration_revision<>OLD.lifecycle_configuration_revision+1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Configuration revision required'; END IF; ELSEIF NEW.lifecycle_configuration_revision<>OLD.lifecycle_configuration_revision THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Unchanged configuration revision'; END IF; END");
    }

    public function down(): void
    {
        if (DB::table('progression_policies')->whereNotNull('approved_at')->exists() || DB::table('year_end_plans')->whereNotNull('approved_at')->exists() || DB::table('class_offerings')->whereNotNull('progression_policy_id')->orWhereNotNull('year_end_plan_id')->exists() || DB::table('audit_events')->where('action', 'enrollment.lifecycle_applied')->exists()) {
            throw new RuntimeException('Rollback refused: lifecycle configuration/history exists.');
        }
        DB::unprepared('DROP TRIGGER IF EXISTS trg_class_offerings_lifecycle_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_class_offerings_lifecycle_bindings');
        Schema::table('class_offerings', function (Blueprint $t) {
            $t->dropForeign('fk_class_offerings_progression');
            $t->dropForeign('fk_class_offerings_year_end');
            $t->dropIndex('ix_class_offerings_progression');
            $t->dropIndex('ix_class_offerings_year_end');
        });
        DB::statement('ALTER TABLE class_offerings DROP CHECK ck_class_offerings_lifecycle_revision');
        Schema::table('class_offerings', fn (Blueprint $t) => $t->dropColumn(['progression_policy_id', 'year_end_plan_id', 'lifecycle_configuration_revision']));
        foreach (['year_end_plan_exams', 'year_end_plans', 'class_progression_rules', 'progression_policies'] as $table) {
            Schema::drop($table);
        }
    }
};
