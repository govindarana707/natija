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
        if ($schema->hasTable('grading_bands')) {
            throw new RuntimeException('grading_bands already exists; review migration state before DDL.');
        }
        $schema->create('grading_bands', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->unsignedBigInteger('grading_policy_id');
            $table->decimal('lower_percent', 5, 2);
            $table->decimal('upper_percent', 5, 2);
            $table->boolean('upper_inclusive')->default(false);
            $table->string('grade_code', 8);
            $table->decimal('grade_point', 6, 2)->nullable();
            $table->boolean('is_ng')->default(false);
            $this->timestamps($table);
            $table->unique(['grading_policy_id', 'lower_percent'], 'uq_grading_bands_1');
            $table->unique(['grading_policy_id', 'grade_code'], 'uq_grading_bands_2');
            $table->foreign('grading_policy_id', 'fk_grading_bands_1')->references('id')->on('grading_policies')->restrictOnDelete()->restrictOnUpdate();
        });
        $checks = [
            'ck_grading_bands_upper_inclusive' => 'upper_inclusive IN (0,1)',
            'ck_grading_bands_is_ng' => 'is_ng IN (0,1)',
            'ck_grading_bands_bounds' => 'lower_percent >= 0 AND lower_percent < upper_percent AND upper_percent <= 100',
            'ck_grading_bands_top' => '(upper_inclusive=1 AND upper_percent=100) OR (upper_inclusive=0 AND upper_percent<100)',
            'ck_grading_bands_points' => '(is_ng=1 AND grade_point IS NULL) OR (is_ng=0 AND grade_point IS NOT NULL AND grade_point>=0)',
            'ck_grading_bands_ng_code' => "is_ng = (grade_code='NG')",
        ];
        foreach ($checks as $name => $predicate) {
            $db->statement("ALTER TABLE grading_bands ADD CONSTRAINT `{$name}` CHECK ({$predicate})");
        }
        $db->unprepared("CREATE TRIGGER trg_grading_bands_insert BEFORE INSERT ON grading_bands FOR EACH ROW
            BEGIN
                IF EXISTS (SELECT 1 FROM exam_classes WHERE grading_policy_id=NEW.grading_policy_id) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Referenced grading bands are immutable';
                END IF;
            END");
        $db->unprepared("CREATE TRIGGER trg_grading_bands_update BEFORE UPDATE ON grading_bands FOR EACH ROW
            BEGIN
                IF EXISTS (SELECT 1 FROM exam_classes WHERE grading_policy_id IN (OLD.grading_policy_id,NEW.grading_policy_id)) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Referenced grading bands are immutable';
                END IF;
            END");
        $db->unprepared("CREATE TRIGGER trg_grading_bands_delete BEFORE DELETE ON grading_bands FOR EACH ROW
            BEGIN
                IF EXISTS (SELECT 1 FROM exam_classes WHERE grading_policy_id=OLD.grading_policy_id) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Referenced grading bands are immutable';
                END IF;
            END");
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->table('grading_bands')->exists()) {
            throw new RuntimeException('Rollback refused: grading_bands contains academic data.');
        }
        Schema::connection($db->getName())->drop('grading_bands');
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
