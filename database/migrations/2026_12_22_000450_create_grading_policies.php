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
        if ($schema->hasTable('grading_policies')) {
            throw new RuntimeException('grading_policies already exists; review migration state before DDL.');
        }
        $schema->create('grading_policies', function (Blueprint $table) {
            $this->storage($table);
            $table->id();
            $table->string('name', 80);
            $table->unsignedInteger('version');
            $table->string('status', 10)->default('Draft')->index();
            $table->string('rounding_mode', 20)->default('HALF_UP');
            $table->unsignedTinyInteger('display_places')->default(2);
            $table->json('policy_contract');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->dateTime('approved_at', 6)->nullable();
            $this->timestamps($table);
            $table->unique(['name', 'version'], 'uq_grading_policies_1');
            $table->foreign('approved_by', 'fk_grading_policies_1')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        $db->statement("ALTER TABLE grading_policies ADD CONSTRAINT ck_grading_policies_status CHECK (status IN ('Draft','Active','Retired'))");
        $db->statement("ALTER TABLE grading_policies ADD CONSTRAINT ck_grading_policies_contract CHECK (version >= 1 AND rounding_mode='HALF_UP' AND display_places=2)");
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->table('grading_policies')->exists()) {
            throw new RuntimeException('Rollback refused: grading_policies contains academic data.');
        }
        Schema::connection($db->getName())->drop('grading_policies');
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
