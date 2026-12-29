<?php

namespace Tests\Feature\Database;

use App\Models\IdentifierSequence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\AcademicDatabaseTestCase;
use Tests\Support\LegacyTeacherAssignment as TeacherAssignment;

class AcademicAssignmentsTest extends AcademicDatabaseTestCase
{
    private const MIGRATIONS = [
        '2026_12_22_000200_create_academic_scopes_and_curriculum.php',
        '2026_12_22_000300_create_rolls_and_enrollments.php',
        '2026_12_22_000400_create_teacher_assignments_and_sequences.php',
    ];

    private const TABLES = ['class_offerings', 'cohorts', 'subjects', 'subject_offerings', 'roll_allocations', 'enrollments', 'enrollment_subject_choices', 'teacher_assignments', 'identifier_sequences'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::MIGRATIONS as $file) {
            $this->migrateFile($file);
        }
    }

    public function test_complete_schema_metadata_reverse_rollback_and_reapplication(): void
    {
        $this->assertSame(1, DB::selectOne('SELECT @@restrict_fk_on_non_standard_key AS enabled')->enabled);
        $this->assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS timezone')->timezone);
        $schema = DB::connection()->getDatabaseName();
        $this->assertSame(24, DB::table('information_schema.tables')->where('TABLE_SCHEMA', $schema)->where('TABLE_TYPE', 'BASE TABLE')->count());
        $constraints = DB::table('information_schema.table_constraints')->where('CONSTRAINT_SCHEMA', $schema);
        $this->assertSame(42, (clone $constraints)->where('CONSTRAINT_TYPE', 'CHECK')->where('ENFORCED', 'YES')->count());
        $this->assertSame(26, (clone $constraints)->where('CONSTRAINT_NAME', 'like', 'uq_%')->count());
        $this->assertSame(24, (clone $constraints)->where('CONSTRAINT_TYPE', 'FOREIGN KEY')->count());
        $this->assertSame(0, DB::table('information_schema.referential_constraints')->where('CONSTRAINT_SCHEMA', $schema)->where(fn ($query) => $query->where('DELETE_RULE', '<>', 'RESTRICT')->orWhere('UPDATE_RULE', '<>', 'RESTRICT'))->count());
        foreach (self::TABLES as $table) {
            $meta = DB::selectOne('SELECT ENGINE AS engine, TABLE_COLLATION AS collation FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
            $this->assertSame('InnoDB', $meta->engine);
            $this->assertSame('utf8mb4_0900_ai_ci', $meta->collation);
            foreach (['created_at', 'updated_at'] as $column) {
                $time = DB::selectOne('SELECT DATA_TYPE AS type, DATETIME_PRECISION AS precision_value, IS_NULLABLE AS nullable FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$table, $column]);
                $this->assertSame('datetime', $time->type);
                $this->assertSame(6, $time->precision_value);
                $this->assertSame('NO', $time->nullable);
            }
        }
        foreach (['cohorts' => ['section_key', 'active_offering_id', 'active_mode'], 'enrollments' => ['active_student_id'], 'enrollment_subject_choices' => ['active_guard'], 'teacher_assignments' => ['active_guard']] as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertSame('STORED GENERATED', DB::selectOne('SELECT EXTRA AS extra FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$table, $column])->extra);
            }
        }
        foreach (array_reverse(self::MIGRATIONS) as $file) {
            $this->rollbackFile($file);
        }
        foreach (self::TABLES as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->assertTrue(Schema::hasColumn('users', 'username'));
        $this->assertSame(0, DB::table('information_schema.triggers')->where('TRIGGER_SCHEMA', $schema)->count());
        foreach (self::MIGRATIONS as $file) {
            $this->migrateFile($file);
        }
        $this->assertSame(2, DB::table('information_schema.triggers')->where('TRIGGER_SCHEMA', $schema)->count());
    }

    public function test_responsible_teacher_uniqueness_reassignment_and_scope_alignment(): void
    {
        $session = $this->academicSession();
        [$offering, $cohort] = $this->scope($session);
        [$otherOffering, $otherCohort] = $this->scope($session, 'Class 10');
        $subject = $this->subjectOffering($offering);
        $otherSubject = $this->subjectOffering($otherOffering, 'MATH-10');
        $actor = $this->actor();
        $teacher = $this->teacher('TCH0001');
        $otherTeacher = $this->teacher('TCH0002');
        $row = ['teacher_id' => $teacher, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'subject_offering_id' => $subject, 'starts_at' => '2026-04-15 02:00:00.123456', 'status' => 'Active', 'reason' => 'Synthetic assignment', 'assigned_by' => $actor];
        $first = DB::table('teacher_assignments')->insertGetId($row);
        $this->rejected(fn () => DB::table('teacher_assignments')->insert(array_replace($row, ['teacher_id' => $otherTeacher])), 1062, 'uq_teacher_assignments_1');
        DB::table('teacher_assignments')->insert(array_replace($row, ['teacher_id' => $otherTeacher, 'status' => 'Planned']));
        DB::table('teacher_assignments')->insert(array_replace($row, ['teacher_id' => $otherTeacher, 'status' => 'Cancelled']));
        $second = DB::transaction(function () use ($first, $row, $otherTeacher) {
            DB::table('teacher_assignments')->where('id', $first)->update(['status' => 'Ended', 'ends_at' => '2026-05-01 00:00:00']);

            return DB::table('teacher_assignments')->insertGetId(array_replace($row, ['teacher_id' => $otherTeacher, 'starts_at' => '2026-05-01 00:00:00']));
        });
        foreach ([['teacher_id' => 99999, 'fk' => 'fk_teacher_assignments_1'], ['cohort_id' => $otherCohort, 'fk' => 'fk_teacher_assignments_2'], ['subject_offering_id' => $otherSubject, 'fk' => 'fk_teacher_assignments_3'], ['assigned_by' => 99999, 'fk' => 'fk_teacher_assignments_4']] as $changes) {
            $fk = $changes['fk'];
            unset($changes['fk']);
            $this->rejected(fn () => DB::table('teacher_assignments')->insert(array_replace($row, ['status' => 'Planned'], $changes)), 1452, $fk);
        }
        foreach ([['status' => 'Unknown', 'check' => 'ck_teacher_assignments_status'], ['ends_at' => $row['starts_at'], 'check' => 'ck_teacher_assignments_dates'], ['ends_at' => '2020-01-01 00:00:00', 'check' => 'ck_teacher_assignments_dates'], ['reason' => ' ', 'check' => 'ck_teacher_assignments_reason']] as $changes) {
            $check = $changes['check'];
            unset($changes['check']);
            $this->rejected(fn () => DB::table('teacher_assignments')->insert(array_replace($row, ['status' => 'Planned'], $changes)), 3819, $check);
        }
        $old = TeacherAssignment::findOrFail($first);
        $this->assertSame('Ended', $old->status);
        $this->assertNull($old->active_guard);
        $this->assertSame($teacher, $old->teacher_id);
        $current = TeacherAssignment::findOrFail($second);
        $this->assertSame(1, $current->active_guard);
        $this->assertSame($otherTeacher, $current->teacher->id);
        $this->assertSame(3, $current->teacher->teacherAssignments->count());
        $this->assertSame($offering, $current->classOffering->id);
        $this->assertSame(4, $current->classOffering->teacherAssignments->count());
        $this->assertSame($cohort, $current->cohort->id);
        $this->assertSame($subject, $current->subjectOffering->id);
        $this->assertSame($actor, $current->assignedBy->id);
        $this->assertInstanceOf(CarbonImmutable::class, $current->starts_at);
        $this->rejected(fn () => DB::table('teachers')->where('id', $teacher)->delete(), 1451, 'fk_teacher_assignments_1');
    }

    public function test_sequence_kinds_scopes_keys_and_positive_counters(): void
    {
        foreach ([['Student', 'global'], ['Teacher', 'global'], ['Examination', 'global'], ['Symbol', 'bs:2083'], ['Symbol', 'bs:2084'], ['Roll', 'cohort:1'], ['Roll', 'cohort:2']] as [$kind, $scope]) {
            DB::table('identifier_sequences')->insert(['kind' => $kind, 'scope_key' => $scope]);
            $this->rejected(fn () => DB::table('identifier_sequences')->insert(['kind' => $kind, 'scope_key' => $scope]), 1062, 'uq_identifier_sequences_1');
        }
        $this->rejected(fn () => DB::table('identifier_sequences')->insert(['kind' => 'Unknown', 'scope_key' => 'global']), 3819, 'ck_identifier_sequences_kind');
        $this->rejected(fn () => DB::table('identifier_sequences')->where('kind', 'Examination')->update(['next_number' => 0]), 3819, 'ck_identifier_sequences_positive');
        $sequence = IdentifierSequence::where('kind', 'Examination')->sole();
        $this->assertSame(1, $sequence->next_number);
        $this->assertSame('global', $sequence->scope_key);
        $this->assertFalse($sequence->isFillable('next_number'));
        $this->assertSame(7, IdentifierSequence::count());
        $migration = require database_path('migrations/'.self::MIGRATIONS[2]);
        try {
            $migration->down();
            $this->fail('Populated counters must block rollback.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Rollback refused', $error->getMessage());
        }
        $this->assertTrue(Schema::hasTable('teacher_assignments'));
        $this->assertSame(7, IdentifierSequence::count());
    }

    private function teacher(string $code): int
    {
        return DB::table('teachers')->insertGetId(['teacher_code' => $code, 'full_name' => 'Synthetic Teacher', 'gender' => 'Test label', 'dob' => '1990-01-01', 'phone' => '0000000000', 'address' => 'Test Address', 'qualification' => 'Test Qualification', 'designation' => 'Teacher', 'joining_date' => '2020-01-01']);
    }
}
