<?php

namespace Tests\Support;

use App\Models\Mark;
use App\Models\TeacherAssignment;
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

        return ['exam_id' => $this->f['exam'], 'class_id' => $this->f['offering'], 'section_label' => $this->f['cohort'], 'exam_subject_id' => $this->f['examSubject'], 'expected_exam_revision' => (int) DB::table('examinations')->where('id', $this->f['exam'])->value('revision'), 'configuration_revision' => (int) $class->configuration_revision, 'roster_revision' => (int) $class->roster_revision, 'source_revision' => (int) $class->source_revision];
    }

    protected function draft(array $rowChanges = [], array $changes = []): array
    {
        $ps = Mark::where('exam_subject_id', $this->f['examSubject'])->value('id');

        return array_replace($this->marksScope() + ['action' => 'save', 'rows' => [array_replace(['mark_id' => $ps, 'expected_revision' => Mark::findOrFail($ps)->revision, 'theory_mark' => '0.00', 'practical_mark' => null, 'theory_absent' => false, 'practical_absent' => false], $rowChanges)]], $changes);
    }

    protected function transition(string $action, array $overrides = []): array
    {
        $data = $this->marksScope() + ['action' => $action, 'confirmed' => 1, 'rows' => Mark::where('exam_subject_id', $this->f['examSubject'])->where('section_label', $this->f['cohort'])->get()->map(fn ($mark) => ['mark_id' => $mark->id, 'expected_revision' => $mark->revision])->all()];
        if (in_array($action, ['verify', 'return', 'correct'], true)) {
            $data['reason'] = 'Explicit synthetic review';
        }

        return array_replace($data, $overrides);
    }

    protected function marksUrl(bool $teacher = false): string
    {
        return $teacher ? '/teacher/marks-entry' : '/admin/marks-entry';
    }

    protected function selectedMarksUrl(bool $teacher = false): string
    {
        return $this->marksUrl($teacher).'?'.http_build_query(array_intersect_key($this->marksScope(), array_flip(['exam_id', 'class_id', 'section_label', 'exam_subject_id'])));
    }

    protected function assignedTeacher(): array
    {
        $user = CombinedTeacherFixtures::account(['name' => 'Synthetic Teacher', 'username' => 'marks.teacher', 'password' => 'synthetic-password', 'role' => 'Teacher', 'status' => 'Active', 'auth_version' => 1, 'must_change_password' => false]);
        $teacher = CombinedTeacherFixtures::create(['teacher_code' => 'TCH0001', 'user_id' => $user->id, 'full_name' => 'Synthetic Educator', 'gender' => 'Test', 'dob' => '1990-01-01', 'phone' => '000', 'address' => 'Private educator address', 'qualification' => 'Test', 'designation' => 'Teacher', 'joining_date' => '2025-01-01']);
        $assignment = TeacherAssignment::forceCreate(['teacher_user_id' => $teacher->id, 'class_id' => $this->f['offering'], 'section_label' => $this->f['cohort'], 'subject_id' => $this->f['subject'], 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'status' => 'Active', 'reason' => 'Synthetic responsibility', 'assigned_by' => $this->admin->id]);
        $this->actingAs($user)->withSession(['staff_auth_version' => 1]);

        return [$user, $assignment];
    }
}
