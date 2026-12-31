<?php

namespace Tests\Feature\Database;

use App\Models\Enrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\AcademicDatabaseTestCase;

class AcademicEnrollmentsTest extends AcademicDatabaseTestCase
{
    public function test_one_student_session_scoped_roll_owner_and_retired_history(): void
    {
        $session = $this->academicSession();
        [$class, $section] = $this->scope($session, 'Class 9', 'Sectioned');
        $actor = $this->actor();
        $student = $this->student();
        $other = $this->student('ST000002');
        $row = $this->enrollmentRow($session, $class, $section, $student, $actor);
        $insert = fn (array $values) => DB::table('enrollments')->insert(array_replace($row, $values));
        foreach (['0', '01', '-1', '12A', '0001', ''] as $invalid) {
            $this->rejected(fn () => $insert(['roll_number' => $invalid, 'roll_next_number' => null]), 3819, 'ck_enrollments_roll_format');
        }
        $this->rejected(fn () => $insert(['roll_number' => '10000', 'roll_next_number' => null]), 1406, 'roll_number');
        $this->rejected(fn () => $insert(['session_id' => $this->academicSession('2084')]), 1452, 'fk_enrollments');
        $id = DB::table('enrollments')->insertGetId($row);
        $this->rejected(fn () => $insert(['section_label' => 'B']), 1062, 'uq_enrollments_student_session');
        $this->rejected(fn () => $insert(['student_id' => $other, 'roll_next_number' => null]), 1062, 'uq_enrollments_roll_scope');
        $insert(['student_id' => $other, 'section_label' => 'B']);
        $this->assertSame(2, Enrollment::where('roll_number', '1')->count());
        $this->rejected(fn () => DB::table('enrollments')->where('id', $id)->delete(), 1644, 'Permanent');
        $this->rejected(fn () => DB::table('classes')->where('id', $class)->delete(), 1451, 'fk_enrollments');
        $this->assertSame($actor, Enrollment::findOrFail($id)->confirmedBy->id);
        $this->assertSame($student, Enrollment::findOrFail($id)->student->id);
        $this->assertSame($session, Enrollment::findOrFail($id)->session->id);
        $this->assertSame($class, Enrollment::findOrFail($id)->schoolClass->id);
        $this->populatedRollbackRefused();
        $this->assertDatabaseCount('enrollments', 2);
    }

    public function test_roll_and_section_history_are_owned_by_the_original_enrollment(): void
    {
        $session = $this->academicSession();
        $student = $this->student();
        $actor = $this->actor();
        [$class, $section] = $this->scope($session);
        $id = DB::table('enrollments')->insertGetId($this->enrollmentRow($session, $class, $section, $student, $actor));
        $row = DB::table('enrollments')->where('id', $id);
        foreach (['roll_number' => '9', 'section_label' => 'B', 'student_id' => 333, 'allocated_by' => 9999] as $field => $value) {
            $this->rejected(fn () => $row->update([$field => $value]), 1644, 'immutable');
        }
        $row->update(['status' => 'Withdrawn', 'ends_on' => '2026-05-01']);
        $this->rejected(fn () => $row->delete(), 1644, 'Permanent');
        $this->assertDatabaseMissing('enrollments', ['roll_number' => '9']);
        $this->assertFalse(Schema::hasTable('enrollment_subject_choices'));
        $this->assertFalse(Schema::hasTable('roll_allocations'));
    }
}
