<?php

namespace Tests\Feature\Database;

use App\Models\AuditEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SecurityDatabaseTestCase;

class SecurityAuditInventoryTest extends SecurityDatabaseTestCase
{
    private const IMPORTS = '2026_12_22_001500_create_marks_imports.php';

    private const AUDIT = '2026_12_22_001600_create_audit_events.php';

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([self::ACCESS, self::IMPORTS, self::AUDIT] as $file) {
            $this->migrateFile($file);
        }
    }

    public function test_complete_inventory_against_approved_dictionary_and_constraint_matrices(): void
    {
        $this->migrateFile('2026_12_23_000100_add_temporary_password_expiry_to_users.php');
        $dictionary = file_get_contents(base_path('docs/19-DATABASE-SCHEMA-AND-RELATIONSHIP-DESIGN.md'));
        $contracts = file_get_contents(base_path('docs/20-DATABASE-CONSTRAINTS-AND-INTEGRITY-DESIGN.md'));
        preg_match_all('/^### \d+\. `([^`]+)`[^\n]*\n(.*?)(?=^### |\z)/ms', $dictionary, $sections, PREG_SET_ORDER);
        $expected = [];
        $expectedIndexes = [];
        foreach ($sections as $section) {
            if (preg_match('/^- \*\*Additional indexes:\*\* (.+)$/m', $section[2], $indexLine)) {
                preg_match_all('/`\(([^)]+)\)`/', $indexLine[1], $indexDefinitions);
                foreach ($indexDefinitions[1] as $definition) {
                    $expectedIndexes[$section[1]][] = explode(',', $definition);
                }
            }
            preg_match_all('/^\| `([^`]+)` \| ([^|]+) \| (Yes|No) \|/m', $section[2], $fields, PREG_SET_ORDER);
            foreach ($fields as $field) {
                $expected[$section[1]][$field[1]] = ['type' => strtoupper(trim(preg_replace('/\s+COLLATE\s+\w+/i', '', $field[2]))), 'nullable' => $field[3] === 'Yes' ? 'YES' : 'NO', 'collation' => preg_match('/COLLATE (\w+)/i', $field[2], $m) ? $m[1] : null];
            }
        }
        $columns = DB::select("SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name, COLUMN_TYPE AS type, IS_NULLABLE AS nullable, COLLATION_NAME AS collation FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME<>'migrations' ORDER BY TABLE_NAME,ORDINAL_POSITION");
        $actual = [];
        foreach ($columns as $column) {
            $actual[$column->table_name][$column->column_name] = $column;
        }
        ksort($expected);
        ksort($actual);
        $this->assertCount(45, $expected);
        $this->assertSame(array_keys($expected), array_keys($actual));
        $differences = [];
        foreach ($expected as $table => $fields) {
            $wanted = array_keys($fields);
            $found = array_keys($actual[$table]);
            sort($wanted);
            sort($found);
            $this->assertSame($wanted, $found, $table);
            foreach ($fields as $name => $field) {
                $column = $actual[$table][$name];
                if ($field['type'] !== strtoupper($column->type) || $field['nullable'] !== $column->nullable || ($field['collation'] !== null && $field['collation'] !== $column->collation)) {
                    $differences[] = $table.'.'.$name.': expected '.json_encode($field).', actual '.json_encode($column);
                }
            }
        }
        $this->assertSame(array_sum(array_map('count', $expected)), count($columns));
        $indexes = [];
        foreach (DB::select('SELECT TABLE_NAME AS table_name,INDEX_NAME AS name,COLUMN_NAME AS column_name FROM information_schema.statistics WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX') as $index) {
            $indexes[$index->table_name][$index->name][] = $index->column_name;
        }
        $indexDifferences = [];
        foreach ($expectedIndexes as $table => $definitions) {
            foreach ($definitions as $definition) {
                $covered = false;
                foreach ($indexes[$table] as $columnsInIndex) {
                    if (array_slice($columnsInIndex, 0, count($definition)) === $definition) {
                        $covered = true;
                    }
                }
                if (! $covered) {
                    $indexDifferences[] = $table.'('.implode(',', $definition).')';
                }
            }
        }

        $database = DB::connection()->getDatabaseName();
        $constraints = DB::table('information_schema.table_constraints')->where('CONSTRAINT_SCHEMA', $database)->where('TABLE_NAME', '<>', 'migrations');
        $this->assertSame(45, (clone $constraints)->where('CONSTRAINT_TYPE', 'PRIMARY KEY')->count());
        $this->assertSame(72, (clone $constraints)->where('CONSTRAINT_TYPE', 'UNIQUE')->count());
        $this->assertSame(83, (clone $constraints)->where('CONSTRAINT_TYPE', 'FOREIGN KEY')->count());
        $this->assertSame(125, (clone $constraints)->where('CONSTRAINT_TYPE', 'CHECK')->where('ENFORCED', 'YES')->count());
        $this->assertSame(28, DB::table('information_schema.triggers')->where('TRIGGER_SCHEMA', $database)->count());
        $this->assertSame(46, DB::table('information_schema.tables')->where('TABLE_SCHEMA', $database)->where('TABLE_TYPE', 'BASE TABLE')->count());
        preg_match_all('/`((?:uq_[a-z0-9_]+|failed_jobs_uuid_unique))\(([^)]+)\)`/', $contracts, $unique, PREG_SET_ORDER);
        $actualUnique = [];
        $uniqueRows = DB::select("SELECT CONSTRAINT_NAME AS name,TABLE_NAME AS table_name,COLUMN_NAME AS column_name FROM information_schema.key_column_usage WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN (SELECT CONSTRAINT_NAME FROM information_schema.table_constraints WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_TYPE='UNIQUE') ORDER BY CONSTRAINT_NAME,ORDINAL_POSITION");
        foreach ($uniqueRows as $row) {
            $actualUnique[$row->name][] = $row->column_name;
        }
        $nameDifferences = [];
        foreach ($unique as $row) {
            $wanted = explode(',', $row[2]);
            if (! isset($actualUnique[$row[1]])) {
                $nameDifferences[] = $row[1];
            } else {
                $this->assertSame($wanted, $actualUnique[$row[1]], $row[1]);
            }
        }
        $this->assertSame([], $nameDifferences);
        $this->assertSame(['uuid'], $actualUnique['failed_jobs_uuid_unique']);
        preg_match_all('/^\| `(fk_[a-z0-9_]+)` \| `([^(`]+)\(([^)]+)\)` \| `([^(`]+)\(([^)]+)\)` \| (RESTRICT|CASCADE) \|/m', $contracts, $foreign, PREG_SET_ORDER);
        $actualForeign = [];
        $rows = DB::select('SELECT k.CONSTRAINT_NAME AS name,k.TABLE_NAME AS child_table,k.COLUMN_NAME AS child_column,k.REFERENCED_TABLE_NAME AS parent_table,k.REFERENCED_COLUMN_NAME AS parent_column,r.DELETE_RULE AS deletion,r.UPDATE_RULE AS updating FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME WHERE k.CONSTRAINT_SCHEMA=DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.CONSTRAINT_NAME,k.ORDINAL_POSITION');
        foreach ($rows as $row) {
            $actualForeign[$row->name]['child_table'] = $row->child_table;
            $actualForeign[$row->name]['parent_table'] = $row->parent_table;
            $actualForeign[$row->name]['child'][] = $row->child_column;
            $actualForeign[$row->name]['parent'][] = $row->parent_column;
            $actualForeign[$row->name]['deletion'] = $row->deletion;
            $actualForeign[$row->name]['updating'] = $row->updating;
        }
        $this->assertCount(83, $foreign);
        $this->assertCount(83, $actualForeign);
        foreach ($foreign as $row) {
            $this->assertSame(['child_table' => $row[2], 'parent_table' => $row[4], 'child' => explode(',', $row[3]), 'parent' => explode(',', $row[5]), 'deletion' => $row[6], 'updating' => 'RESTRICT'], $actualForeign[$row[1]], $row[1]);
        }
        preg_match_all('/`(ck_[a-z0-9_]+)`/', $contracts, $checkNames);
        $expectedChecks = array_unique($checkNames[1]);
        $actualChecks = (clone $constraints)->where('CONSTRAINT_TYPE', 'CHECK')->pluck('CONSTRAINT_NAME')->all();
        $this->assertSame([], array_values(array_diff($expectedChecks, $actualChecks)));
        $extraChecks = array_values(array_diff($actualChecks, $expectedChecks));
        sort($extraChecks);
        $this->assertSame([], $extraChecks, 'Every implemented CHECK must be aligned in the approved matrix.');
        fwrite(STDOUT, "\nINVENTORY ".json_encode(['tables' => count($actual), 'columns' => count($columns), 'column_discrepancies' => $differences, 'missing_logical_indexes' => $indexDifferences, 'retained_framework_unique_name' => 'failed_jobs_uuid_unique (retained framework name aligned in docs/20)', 'supplemental_checks' => $extraChecks])."\n");
        $this->assertSame([], $differences, 'Column discrepancies are printed in inventory; reconcile rather than silently amend contracts.');
        $this->assertSame([], $indexDifferences, 'Missing approved logical indexes are printed in inventory.');
    }

    public function test_reverse_empty_rollback_reapplication_and_session_infrastructure_preservation(): void
    {
        foreach (array_reverse([self::ACCESS, self::IMPORTS, self::AUDIT]) as $file) {
            $this->rollbackFile($file);
        }
        foreach (['result_lookup_keys', 'result_access_grants', 'marks_imports', 'audit_events'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->assertFalse(Schema::hasColumn('sessions', 'auth_version'));
        $this->assertTrue(Schema::hasColumn('users', 'username'));
        foreach ([self::ACCESS, self::IMPORTS, self::AUDIT] as $file) {
            $this->migrateFile($file);
        }
        $this->assertTrue(Schema::hasColumn('sessions', 'auth_version'));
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
        $migration = require database_path('migrations/'.self::AUDIT);
        try {
            $migration->down();
            $this->fail('Audit history must block rollback.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Rollback refused', $e->getMessage());
        }
        $this->assertSame(2, AuditEvent::count());
    }
}
