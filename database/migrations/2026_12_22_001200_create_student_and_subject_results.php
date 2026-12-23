<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['student_results', 'subject_results'];

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = Schema::connection($db->getName());
        foreach (self::TABLES as $table) {
            if ($schema->hasTable($table)) {
                throw new RuntimeException("Result table {$table} already exists; review migration state before DDL.");
            }
        }
        $schema->create('student_results', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('result_run_id');
            $table->unsignedBigInteger('exam_class_id');
            $table->unsignedBigInteger('participant_id');
            $table->json('identity_snapshot');
            $table->decimal('applicable_max_total', 14, 2)->nullable();
            $table->decimal('obtained_total', 14, 2)->nullable();
            $table->decimal('percentage_display', 5, 2)->nullable();
            $table->decimal('weighted_grade_sum', 20, 4)->nullable();
            $table->decimal('credit_sum', 14, 2)->nullable();
            $table->decimal('gpa_display', 6, 2)->nullable();
            $table->string('result_status', 12)->default('Incomplete');
            $table->binary('comparability_signature', 32, true)->nullable();
            $table->unsignedInteger('rank_number')->nullable();
            $table->json('comparability_snapshot')->nullable();
            $this->timestamps($table);
            $table->unique(['result_run_id', 'participant_id'], 'uq_student_results_1');
            $table->unique(['id', 'participant_id'], 'uq_student_results_2');
            $table->unique(['id', 'result_run_id'], 'uq_student_results_3');
            $table->index(['result_run_id', 'comparability_signature', 'rank_number'], 'student_results_merit_index');
            $table->foreign(['result_run_id', 'exam_class_id'], 'fk_student_results_1')->references(['id', 'exam_class_id'])->on('result_runs')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['participant_id', 'exam_class_id'], 'fk_student_results_2')->references(['id', 'exam_class_id'])->on('exam_participants')->restrictOnDelete()->restrictOnUpdate();
        });
        $schema->create('subject_results', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('student_result_id');
            $table->unsignedBigInteger('participant_id');
            $table->unsignedBigInteger('participant_subject_id');
            $table->unsignedBigInteger('submitted_mark_id')->index();
            $table->json('configuration_snapshot');
            $table->decimal('subject_obtained', 9, 2)->nullable();
            $table->decimal('subject_max', 9, 2);
            $table->boolean('component_passed')->default(false);
            $table->string('result_status', 12)->default('Incomplete');
            $table->unsignedBigInteger('threshold_band_id')->nullable();
            $table->string('grade_code', 8)->nullable();
            $table->decimal('grade_point', 6, 2)->nullable();
            $table->string('failure_reason')->nullable();
            $this->timestamps($table);
            $table->unique(['student_result_id', 'participant_subject_id'], 'uq_subject_results_1');
            $table->foreign(['student_result_id', 'participant_id'], 'fk_subject_results_1')->references(['id', 'participant_id'])->on('student_results')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['participant_subject_id', 'participant_id'], 'fk_subject_results_2')->references(['id', 'participant_id'])->on('participant_subjects')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['submitted_mark_id', 'participant_subject_id'], 'fk_subject_results_3')->references(['id', 'participant_subject_id'])->on('submitted_marks')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('threshold_band_id', 'fk_subject_results_4')->references('id')->on('grading_bands')->restrictOnDelete()->restrictOnUpdate();
        });
        $checks = [
            'student_results' => [
                'ck_student_results_result_status' => "result_status IN ('Pass','NG','Incomplete','Invalid')",
                'ck_student_results_totals' => '(applicable_max_total IS NULL OR applicable_max_total>0) AND (obtained_total IS NULL OR obtained_total>=0) AND (obtained_total IS NULL OR applicable_max_total IS NULL OR obtained_total<=applicable_max_total)',
                'ck_student_results_percentage' => 'percentage_display IS NULL OR percentage_display BETWEEN 0 AND 100',
                'ck_student_results_gpa' => '(weighted_grade_sum IS NULL OR weighted_grade_sum>=0) AND (credit_sum IS NULL OR credit_sum>0) AND (gpa_display IS NULL OR gpa_display>=0)',
                'ck_student_results_ng_gpa' => "result_status <> 'NG' OR gpa_display IS NULL",
                'ck_student_results_unfinished_gpa' => "result_status NOT IN ('Incomplete','Invalid') OR gpa_display IS NULL",
                'ck_student_results_rank' => "(rank_number IS NULL) OR (rank_number>=1 AND result_status='Pass' AND comparability_signature IS NOT NULL)",
                'ck_student_results_complete' => "result_status NOT IN ('Pass','NG') OR (applicable_max_total IS NOT NULL AND obtained_total IS NOT NULL AND percentage_display IS NOT NULL)",
                'ck_student_results_pass_gpa' => "result_status <> 'Pass' OR (weighted_grade_sum IS NOT NULL AND credit_sum IS NOT NULL AND gpa_display IS NOT NULL)",
            ],
            'subject_results' => [
                'ck_subject_results_component_passed' => 'component_passed IN (0,1)',
                'ck_subject_results_result_status' => "result_status IN ('Pass','NG','Incomplete','Invalid')",
                'ck_subject_results_totals' => 'subject_max>0 AND (subject_obtained IS NULL OR subject_obtained BETWEEN 0 AND subject_max)',
                'ck_subject_results_ng_points' => "result_status <> 'NG' OR grade_point IS NULL",
                'ck_subject_results_complete_grade' => "(result_status NOT IN ('Pass','NG')) OR (subject_obtained IS NOT NULL AND grade_code IS NOT NULL AND ((result_status='NG' AND grade_code='NG' AND grade_point IS NULL) OR (result_status='Pass' AND grade_code<>'NG' AND grade_point IS NOT NULL AND component_passed=1)))",
            ],
        ];
        foreach ($checks as $table => $predicates) {
            foreach ($predicates as $name => $predicate) {
                $db->statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` CHECK ({$predicate})");
            }
        }
        // Only unsealed Running rows can be assembled/edited; failed staging can be cleaned.
        $db->unprepared("CREATE TRIGGER trg_student_results_insert BEFORE INSERT ON student_results FOR EACH ROW
            BEGIN
                IF EXISTS (SELECT 1 FROM result_runs WHERE id=NEW.result_run_id AND status<>'Running') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Student results require an unsealed Running run';
                END IF;
            END");
        $db->unprepared("CREATE TRIGGER trg_student_results_update BEFORE UPDATE ON student_results FOR EACH ROW
            BEGIN
                IF EXISTS (SELECT 1 FROM result_runs WHERE id IN (OLD.result_run_id,NEW.result_run_id) AND status<>'Running') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Student result revision is sealed';
                END IF;
            END");
        $db->unprepared("CREATE TRIGGER trg_student_results_delete BEFORE DELETE ON student_results FOR EACH ROW
            BEGIN
                IF EXISTS (SELECT 1 FROM result_runs WHERE id=OLD.result_run_id AND status='Complete') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Student result revision is sealed';
                END IF;
            END");
        $db->unprepared("CREATE TRIGGER trg_subject_results_insert BEFORE INSERT ON subject_results FOR EACH ROW
            BEGIN
                IF EXISTS (SELECT 1 FROM student_results s JOIN result_runs r ON r.id=s.result_run_id WHERE s.id=NEW.student_result_id AND r.status<>'Running') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Subject results require an unsealed Running run';
                END IF;
            END");
        $db->unprepared("CREATE TRIGGER trg_subject_results_update BEFORE UPDATE ON subject_results FOR EACH ROW
            BEGIN
                IF EXISTS (SELECT 1 FROM student_results s JOIN result_runs r ON r.id=s.result_run_id WHERE s.id IN (OLD.student_result_id,NEW.student_result_id) AND r.status<>'Running') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Subject result revision is sealed';
                END IF;
            END");
        $db->unprepared("CREATE TRIGGER trg_subject_results_delete BEFORE DELETE ON subject_results FOR EACH ROW
            BEGIN
                IF EXISTS (SELECT 1 FROM student_results s JOIN result_runs r ON r.id=s.result_run_id WHERE s.id=OLD.student_result_id AND r.status='Complete') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Subject result revision is sealed';
                END IF;
            END");
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        foreach (self::TABLES as $table) {
            if ($db->table($table)->exists()) {
                throw new RuntimeException("Rollback refused: {$table} contains result history.");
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
