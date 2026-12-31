<?php

namespace Tests\Feature\Database;

use App\Models\TeacherAssignment;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicDatabaseTestCase;
use Tests\Support\CombinedTeacherFixtures;

class AcademicAssignmentsTest extends AcademicDatabaseTestCase
{
    public function test_active_scope_is_unique_and_reassignment_preserves_closed_intervals(): void
    {
        $session = $this->academicSession();
        [$class, $label] = $this->scope($session, 'Class 9', 'Sectioned');
        $actor = $this->actor();
        $teacher = CombinedTeacherFixtures::create([]);
        $other = CombinedTeacherFixtures::create([]);
        $row = ['teacher_user_id' => $teacher->id, 'class_id' => $class, 'section_label' => $label,
            'subject_id' => $this->subject($class), 'starts_at' => '2026-06-01 00:00:00.123456',
            'assigned_by' => $actor, 'status' => 'Active', 'reason' => 'Synthetic scope'];
        $bad = fn ($change) => DB::table('teacher_assignments')->insert(array_replace($row, $change));
        $this->rejected(fn () => $bad(['section_label' => '']), 1644, 'Section label');
        $this->rejected(fn () => $bad(['reason' => '  ']), 3819, 'ck_teacher_assignments_reason');
        $this->rejected(fn () => $bad(['ends_at' => $row['starts_at']]), 3819, 'ck_teacher_assignments_dates');
        $this->rejected(fn () => $bad(['subject_id' => 909090]), 1452, 'fk_teacher_assignments_3');
        $first = TeacherAssignment::forceCreate($row);
        $this->rejected(fn () => $bad(['teacher_user_id' => $other->id]), 1062, 'uq_teacher_assignments_1');
        $this->rejected(fn () => DB::table('subjects')->where('id', $row['subject_id'])->delete(), 1451, 'fk_teacher_assignments_3');
        $this->assertSame('123456', $first->fresh()->starts_at->format('u'));
        $this->assertSame($teacher->id, $first->teacher->id);
        $this->assertSame($class, $first->schoolClass->id);
        $this->assertSame($actor, $first->assignedBy->id);
        $this->assertSame($row['subject_id'], $first->subject->id);
        $handoff = '2026-06-05 00:00:00.123456';
        $first->forceFill(['status' => 'Ended', 'ends_at' => $handoff])->save();
        $replacement = TeacherAssignment::forceCreate(array_replace($row, ['teacher_user_id' => $other->id, 'starts_at' => $handoff]));
        $this->assertSame($other->id, TeacherAssignment::where('status', 'Active')->sole()->teacher_user_id);
        $this->assertSame($teacher->id, $first->fresh()->teacher_user_id);
        $this->assertTrue($first->fresh()->ends_at->equalTo($replacement->fresh()->starts_at));
        $this->populatedRollbackRefused();
    }
}
