<?php

namespace Tests\Feature\Database;

use App\Models\AuditEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\AcademicDatabaseTestCase;

class SecurityAuditInventoryTest extends AcademicDatabaseTestCase
{
    public function test_inventory_constraints_and_guardrails_match_the_final_dictionary(): void
    {
        $database = DB::connection()->getDatabaseName();
        $expected = ['academic_sessions', 'audit_events', 'classes', 'enrollments', 'exam_classes', 'exam_participants', 'exam_subjects', 'examinations', 'marks', 'school_profile', 'student_results', 'students', 'subjects', 'teacher_assignments', 'users'];
        $physical = Schema::getTableListing($database, false);
        sort($physical);
        $this->assertCount(19, $physical);
        $this->assertSame($expected, array_values(array_diff($physical, ['cache', 'cache_locks', 'sessions', 'migrations'])));
        $this->assertSame(0, DB::table('information_schema.views')->where('TABLE_SCHEMA', $database)->count());
        $constraints = DB::table('information_schema.table_constraints')->where('TABLE_SCHEMA', $database);
        $this->assertSame(19, (clone $constraints)->where('CONSTRAINT_TYPE', 'PRIMARY KEY')->count());
        $this->assertSame(40, (clone $constraints)->where('CONSTRAINT_TYPE', 'FOREIGN KEY')->count());
        $this->assertSame(0, (clone $constraints)->where('ENFORCED', 'NO')->count());
        $this->assertSame(26, DB::table('information_schema.triggers')->where('TRIGGER_SCHEMA', $database)->count());
        $this->assertSame(0, DB::table('information_schema.referential_constraints')->where('constraint_schema', $database)->whereIn('DELETE_RULE', ['CASCADE', 'SET NULL'])->where('TABLE_NAME', '<>', 'sessions')->count());
        $this->assertSame('CASCADE', DB::table('information_schema.referential_constraints')
            ->where('constraint_schema', $database)->where('TABLE_NAME', 'sessions')->where('REFERENCED_TABLE_NAME', 'users')->value('DELETE_RULE'));
        foreach ($physical as $table) {
            $this->assertSame('InnoDB', DB::table('information_schema.tables')->where('TABLE_SCHEMA', $database)->where('TABLE_NAME', $table)->value('ENGINE'));
        }
        $this->assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone zone_value')->zone_value);
        $this->assertSame(1, (int) DB::selectOne('SELECT @@foreign_key_checks enabled')->enabled);
    }

    public function test_an_existing_account_blocks_baseline_ddl_and_session_destruction(): void
    {
        $actor = $this->actor();
        DB::table('sessions')->insert(['id' => 'synthetic-session', 'user_id' => $actor, 'payload' => 'synthetic-opaque', 'last_activity' => time()]);
        $migration = require glob(database_path('migrations/*ds09*'))[0];
        try {
            $migration->up();
            $this->fail('Occupied baseline must block installation');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('clean development baseline', $error->getMessage());
        }
        $this->populatedRollbackRefused();
        $this->assertDatabaseHas('sessions', ['user_id' => $actor, 'payload' => 'synthetic-opaque']);
        $this->assertDatabaseHas('users', ['id' => $actor]);
    }

    public function test_staff_system_actor_json_references_and_append_only_rows(): void
    {
        $actor = $this->actor();
        $row = ['actor_id' => $actor, 'actor_kind' => 'Staff', 'action' => 'Synthetic.Change', 'entity_type' => 'Synthetic.Entity', 'entity_id' => 777, 'correlation_id' => '00000000-0000-4000-8000-000000000001', 'before_data' => '{"revision":1}', 'after_data' => '{"revision":2}'];
        $this->rejected(fn () => DB::table('audit_events')->insert(array_replace($row, ['actor_kind' => 'Unknown'])), 3819, 'ck_audit_events_actor_kind');
        $this->rejected(fn () => DB::table('audit_events')->insert(array_replace($row, ['actor_id' => null])), 3819, 'ck_audit_events_staff_actor');
        $this->rejected(fn () => DB::table('audit_events')->insert(array_replace($row, ['actor_id' => 99999])), 1452, 'fk_audit_events_1');
        $this->rejected(fn () => DB::table('audit_events')->insert(array_replace($row, ['before_data' => 'invalid json'])), 3140, 'Invalid JSON');
        $id = DB::table('audit_events')->insertGetId($row);
        DB::table('audit_events')->insert(array_replace($row, ['actor_id' => null, 'actor_kind' => 'System', 'entity_id' => null, 'before_data' => null]));
        $model = AuditEvent::findOrFail($id);
        $this->assertSame($actor, $model->actor->id);
        $this->assertSame(['revision' => 1], $model->before_data);
        $this->assertSame(['revision' => 2], $model->after_data);
        $this->assertArrayNotHasKey('before_data', $model->toArray());
        $this->assertNotNull($model->occurred_at);
        $this->assertSame(777, $model->entity_id);
        $this->rejected(fn () => DB::table('users')->where('id', $actor)->delete(), 1451, 'fk_audit_events_1');
        $this->rejected(fn () => DB::table('audit_events')->where('id', $id)->update(['reason' => 'Edited']), 1644, 'Academic audit events are append-only');
        $this->rejected(fn () => DB::table('audit_events')->where('id', $id)->delete(), 1644, 'Academic audit events are append-only');
        $this->populatedRollbackRefused();
        $this->assertSame(2, AuditEvent::count());
    }
}
