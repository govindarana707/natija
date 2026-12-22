<?php

namespace Tests\Feature\Database;

use App\Models\Enrollment;
use App\Models\EnrollmentSubjectChoice;
use App\Models\RollAllocation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\AcademicDatabaseTestCase;

class AcademicEnrollmentsTest extends AcademicDatabaseTestCase
{
    private const MIGRATION = '2026_12_22_000300_create_rolls_and_enrollments.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFile('2026_12_22_000200_create_academic_scopes_and_curriculum.php');
        $this->migrateFile(self::MIGRATION);
    }

    public function test_empty_rollback_reapplication_and_populated_history_guard(): void
    {
        $this->rollbackFile(self::MIGRATION);
        $this->assertFalse(Schema::hasTable('enrollments'));
        $this->assertTrue(Schema::hasTable('cohorts'));
        $this->migrateFile(self::MIGRATION);
        [$offering, $cohort] = $this->scope($this->academicSession());
        $student = $this->student();
        DB::table('roll_allocations')->insert($this->rollRow($cohort, $student, $this->actor()));
        $migration = require database_path('migrations/'.self::MIGRATION);
        try {
            $migration->down();
            $this->fail('Reserved rolls must block destructive rollback.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Rollback refused', $error->getMessage());
        }
        $this->assertTrue(Schema::hasTable('enrollment_subject_choices'));
        $this->assertSame(1, DB::table('roll_allocations')->count());
    }

    public function test_roll_uniqueness_format_ownership_and_permanent_retirement(): void
    {
        $session = $this->academicSession();
        [, $a] = $this->scope($session);
        [, $b] = $this->scope($session, 'Class 10');
        $actor = $this->actor();
        $student = $this->student();
        $other = $this->student('ST000002');
        $row = $this->rollRow($a, $student, $actor);
        $id = DB::table('roll_allocations')->insertGetId($row);
        DB::table('roll_allocations')->insert($this->rollRow($b, $other, $actor));
        DB::table('roll_allocations')->insert($this->rollRow($a, $other, $actor, '9999'));
        $this->rejected(fn () => DB::table('roll_allocations')->insert($this->rollRow($a, $other, $actor)), 1062, 'uq_roll_allocations_1');
        foreach (['0', '01', '-1', '9x'] as $invalid) {
            $this->rejected(fn () => DB::table('roll_allocations')->insert(array_replace($row, ['roll_number' => $invalid])), 3819, 'ck_roll_allocations_roll_format');
        }
        $this->rejected(fn () => DB::table('roll_allocations')->insert(array_replace($row, ['roll_number' => '10000'])), 1406, 'roll_number');
        $this->rejected(fn () => DB::table('roll_allocations')->insert(array_replace($row, ['roll_number' => '2', 'allocation_mode' => 'Unknown'])), 3819, 'ck_roll_allocations_allocation_mode');
        foreach (['id' => 99999, 'cohort_id' => $b, 'student_id' => $other, 'roll_number' => '2'] as $column => $value) {
            $this->rejected(fn () => DB::table('roll_allocations')->where('id', $id)->update([$column => $value]), 1644, 'Roll reservation identity is immutable');
        }
        $this->rejected(fn () => DB::table('roll_allocations')->where('id', $id)->delete(), 1644, 'Roll reservations cannot be deleted');
        foreach (['cohort_id' => 'fk_roll_allocations_1', 'student_id' => 'fk_roll_allocations_2', 'allocated_by' => 'fk_roll_allocations_3'] as $field => $fk) {
            $this->rejected(fn () => DB::table('roll_allocations')->insert(array_replace($row, ['roll_number' => '2', $field => 99999])), 1452, $fk);
        }
        $this->assertSame('1', RollAllocation::findOrFail($id)->roll_number);
    }

    public function test_active_enrollment_transfer_and_return_preserve_original_segments_and_rolls(): void
    {
        $session = $this->academicSession();
        [$offering, $a] = $this->scope($session);
        [$otherOffering, $b] = $this->scope($session, 'Class 10');
        $actor = $this->actor();
        $student = $this->student();
        $rollA = DB::table('roll_allocations')->insertGetId($this->rollRow($a, $student, $actor));
        $rollB = DB::table('roll_allocations')->insertGetId($this->rollRow($b, $student, $actor));
        $row = $this->enrollmentRow($session, $offering, $a, $student, $actor) + ['roll_allocation_id' => $rollA, 'status' => 'Active'];
        $first = DB::table('enrollments')->insertGetId($row);
        $target = $this->enrollmentRow($session, $otherOffering, $b, $student, $actor) + ['roll_allocation_id' => $rollB, 'status' => 'Active', 'previous_enrollment_id' => $first];
        $this->rejected(fn () => DB::table('enrollments')->insert($target), 1062, 'uq_enrollments_1');
        $second = DB::transaction(function () use ($first, $target) {
            DB::table('enrollments')->where('id', $first)->update(['status' => 'Transferred', 'ends_on' => '2026-05-01']);

            return DB::table('enrollments')->insertGetId(array_replace($target, ['change_kind' => 'Transfer', 'starts_on' => '2026-05-02']));
        });
        DB::transaction(function () use ($second, $row) {
            DB::table('enrollments')->where('id', $second)->update(['status' => 'Transferred', 'ends_on' => '2026-06-01']);
            DB::table('enrollments')->insert(array_replace($row, ['previous_enrollment_id' => $second, 'change_kind' => 'Reentry', 'starts_on' => '2026-06-02']));
        });
        $original = Enrollment::findOrFail($first);
        $this->assertSame('Transferred', $original->status);
        $this->assertNull($original->active_student_id);
        $this->assertSame($a, $original->cohort_id);
        $this->assertSame($rollA, $original->roll_allocation_id);
        $this->assertSame($second, $original->nextEnrollments->sole()->id);
        $this->assertSame($first, Enrollment::findOrFail($second)->previousEnrollment->id);
        $this->assertSame(3, Enrollment::count());
        $this->assertSame(2, RollAllocation::count());
        $this->assertSame(1, Enrollment::where('status', 'Active')->count());
        $this->assertSame(2, $original->rollAllocation->enrollments->count());
        $this->assertSame($student, $original->student->id);
        $this->assertSame(3, $original->student->enrollments->count());
        $this->assertSame($actor, $original->confirmedBy->id);
        $this->assertSame($offering, $original->classOffering->id);
        $this->assertSame($session, $original->session->id);
        $this->assertSame($a, $original->cohort->id);
        $this->assertInstanceOf(CarbonImmutable::class, $original->starts_on);
        $this->assertSame('123456', $original->confirmed_at->format('u'));
        $this->assertSame(1, $original->revision);
        $this->rejected(fn () => DB::table('enrollments')->where('id', $first)->delete(), 1451, 'fk_enrollments_5');
    }

    public function test_scope_alignment_pending_null_rolls_and_enrollment_checks(): void
    {
        $key = DB::selectOne("SELECT IS_NULLABLE AS nullable FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cohorts' AND COLUMN_NAME='section_key'");
        $this->assertSame('NO', $key->nullable);
        $session = $this->academicSession();
        [$offering, $cohort] = $this->scope($session);
        [$otherOffering, $otherCohort] = $this->scope($session, 'Class 10');
        $otherSession = $this->academicSession('2084');
        $actor = $this->actor();
        $student = $this->student();
        $other = $this->student('ST000002');
        $wrongRoll = DB::table('roll_allocations')->insertGetId($this->rollRow($cohort, $other, $actor));
        $row = $this->enrollmentRow($session, $offering, $cohort, $student, $actor);
        $id = DB::table('enrollments')->insertGetId($row);
        DB::table('enrollments')->insert($row);
        $this->assertNull(Enrollment::findOrFail($id)->rollAllocation);
        foreach ([
            [['student_id' => 99999], 'fk_enrollments_1'],
            [['session_id' => $otherSession], 'fk_enrollments_2'],
            [['cohort_id' => $otherCohort], 'fk_enrollments_3'],
            [['roll_allocation_id' => $wrongRoll], 'fk_enrollments_4'],
            [['previous_enrollment_id' => 99999], 'fk_enrollments_5'],
            [['confirmed_by' => 99999], 'fk_enrollments_6'],
        ] as [$changes, $fk]) {
            $this->rejected(fn () => DB::table('enrollments')->insert(array_replace($row, $changes)), 1452, $fk);
        }
        foreach ([
            [['change_kind' => 'Unknown'], 'ck_enrollments_change_kind'],
            [['status' => 'Unknown', 'ends_on' => '2026-06-01'], 'ck_enrollments_status'],
            [['ends_on' => '2026-01-01'], 'ck_enrollments_dates'],
            [['status' => 'Active', 'ends_on' => '2026-06-01'], 'ck_enrollments_active_dates'],
            [['status' => 'Completed'], 'ck_enrollments_terminal_dates'],
            [['revision' => 0], 'ck_enrollments_revision'],
            [['change_reason' => ' '], 'ck_enrollments_reason'],
        ] as [$changes, $check]) {
            $this->rejected(fn () => DB::table('enrollments')->insert(array_replace($row, $changes)), 3819, $check);
        }
    }

    public function test_optional_choices_scope_current_uniqueness_and_retired_history(): void
    {
        $session = $this->academicSession();
        [$offering, $cohort] = $this->scope($session);
        [$otherOffering, $otherCohort] = $this->scope($session, 'Class 10');
        $actor = $this->actor();
        $student = $this->student();
        $enrollment = DB::table('enrollments')->insertGetId($this->enrollmentRow($session, $offering, $cohort, $student, $actor));
        $otherEnrollment = DB::table('enrollments')->insertGetId($this->enrollmentRow($session, $otherOffering, $otherCohort, $student, $actor));
        $subject = $this->subjectOffering($offering);
        $otherSubject = $this->subjectOffering($otherOffering, 'MATH-10');
        $row = ['enrollment_id' => $enrollment, 'class_offering_id' => $offering, 'subject_offering_id' => $subject, 'selected_at' => '2026-04-15 02:00:00.123456', 'selected_by' => $actor];
        $first = DB::table('enrollment_subject_choices')->insertGetId($row);
        $this->rejected(fn () => DB::table('enrollment_subject_choices')->insert($row), 1062, 'uq_enrollment_subject_choices_1');
        DB::table('enrollment_subject_choices')->where('id', $first)->update(['ended_at' => '2026-04-16 00:00:00']);
        DB::table('enrollment_subject_choices')->insert($row + ['ended_at' => '2026-04-17 00:00:00']);
        $current = DB::table('enrollment_subject_choices')->insertGetId($row);
        foreach ([['enrollment_id' => $otherEnrollment, 'fk' => 'fk_enrollment_subject_choices_1'], ['subject_offering_id' => $otherSubject, 'fk' => 'fk_enrollment_subject_choices_2'], ['selected_by' => 99999, 'fk' => 'fk_enrollment_subject_choices_3']] as $changes) {
            $fk = $changes['fk'];
            unset($changes['fk']);
            $this->rejected(fn () => DB::table('enrollment_subject_choices')->insert(array_replace($row, ['ended_at' => '2026-04-18 00:00:00'], $changes)), 1452, $fk);
        }
        $this->rejected(fn () => DB::table('enrollment_subject_choices')->where('id', $current)->update(['ended_at' => '2026-04-14 00:00:00']), 3819, 'ck_enrollment_subject_choices_dates');
        $choice = EnrollmentSubjectChoice::findOrFail($current);
        $this->assertSame('Optional', $choice->subjectOffering->requirement_kind);
        $this->assertSame($enrollment, $choice->enrollment->id);
        $this->assertSame(3, $choice->enrollment->subjectChoices->count());
        $this->assertSame($offering, $choice->classOffering->id);
        $this->assertSame($actor, $choice->selectedBy->id);
        $this->assertSame(1, $choice->active_guard);
        $this->assertNull(EnrollmentSubjectChoice::findOrFail($first)->active_guard);
        $this->assertSame('123456', $choice->selected_at->format('u'));
        $this->rejected(fn () => DB::table('enrollments')->where('id', $enrollment)->delete(), 1451, 'fk_enrollment_subject_choices_1');
    }
}
