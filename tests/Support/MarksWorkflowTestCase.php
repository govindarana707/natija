<?php

namespace Tests\Support;

use App\Models\MarksBatch;
use App\Models\MarksEntry;
use App\Models\ParticipantSubject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

abstract class MarksWorkflowTestCase extends ExaminationWorkflowTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->finalizeRoster();
        // Synthetic isolated state fixture; real transitions are covered by ExaminationLifecycleTest.
        DB::table('examinations')->where('id', $this->f['exam'])->update(['status' => 'Marks Entry']);
    }

    protected function marksScope(): array
    {
        $class = DB::table('exam_classes')->where('id', $this->f['class'])->first();

        return ['exam_id' => $this->f['exam'], 'class_offering_id' => $this->f['offering'], 'cohort_id' => $this->f['cohort'], 'exam_subject_id' => $this->f['examSubject'], 'expected_exam_revision' => (int) DB::table('examinations')->where('id', $this->f['exam'])->value('revision'), 'configuration_revision' => (int) $class->configuration_revision, 'roster_revision' => (int) $class->roster_revision, 'batch_revision' => MarksBatch::where('exam_subject_id', $this->f['examSubject'])->where('cohort_id', $this->f['cohort'])->value('draft_revision') ?? 0];
    }

    protected function draft(array $rowChanges = [], array $changes = []): array
    {
        $ps = ParticipantSubject::where('exam_subject_id', $this->f['examSubject'])->value('id');

        return array_replace($this->marksScope() + ['action' => 'save', 'rows' => [array_replace(['participant_subject_id' => $ps, 'expected_revision' => MarksEntry::where('participant_subject_id', $ps)->value('revision') ?? 0, 'theory_mark' => '0.00', 'practical_mark' => null, 'theory_absent' => false, 'practical_absent' => false], $rowChanges)]], $changes);
    }

    protected function marksUrl(bool $teacher = false): string
    {
        return $teacher ? '/teacher/marks-entry' : '/admin/marks-entry';
    }

    protected function selectedMarksUrl(bool $teacher = false): string
    {
        return $this->marksUrl($teacher).'?'.http_build_query(array_intersect_key($this->marksScope(), array_flip(['exam_id', 'class_offering_id', 'cohort_id', 'exam_subject_id'])));
    }

    protected function assignedTeacher(): array
    {
        $user = User::forceCreate(['name' => 'Synthetic Teacher', 'username' => 'marks.teacher', 'password' => 'synthetic-password', 'role' => 'Teacher', 'status' => 'Active', 'auth_version' => 1, 'must_change_password' => false]);
        $teacher = Teacher::forceCreate(['teacher_code' => 'TCH0001', 'user_id' => $user->id, 'full_name' => 'Synthetic Educator', 'gender' => 'Test', 'dob' => '1990-01-01', 'phone' => '000', 'address' => 'Private educator address', 'qualification' => 'Test', 'designation' => 'Teacher', 'joining_date' => '2025-01-01']);
        $assignment = TeacherAssignment::forceCreate(['teacher_id' => $teacher->id, 'class_offering_id' => $this->f['offering'], 'cohort_id' => $this->f['cohort'], 'subject_offering_id' => $this->f['subject'], 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'status' => 'Active', 'reason' => 'Synthetic responsibility', 'assigned_by' => $this->admin->id]);
        $this->actingAs($user)->withSession(['staff_auth_version' => 1]);

        return [$user, $assignment];
    }
}
