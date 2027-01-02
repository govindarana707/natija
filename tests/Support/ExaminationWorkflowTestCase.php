<?php

namespace Tests\Support;

use App\Models\ExamSubject;
use App\Models\SchoolProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

abstract class ExaminationWorkflowTestCase extends ExaminationDatabaseTestCase
{
    protected User $admin;

    protected array $f;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'workflow.admin', 'password' => 'synthetic-password', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $session = $this->academicSession();
        [$offering,$cohort] = $this->scope($session);
        $exam = DB::table('examinations')->insertGetId($this->examRow($session));
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $session, $offering));
        $subject = $this->subject($offering, 'COMP-9', 'Compulsory');
        $examSubject = DB::table('exam_subjects')->insertGetId($this->examSubjectRow($class, $offering, $subject));
        $student = $this->student();
        $enrollment = DB::table('enrollments')->insertGetId($this->enrollmentRow($session, $offering, $cohort, $student, $this->admin->id) + ['status' => 'Active']);
        $this->f = compact('session', 'offering', 'cohort', 'exam', 'class', 'subject', 'examSubject', 'student', 'enrollment');
    }

    protected function workflowUrl(string $operation = 'roster'): string
    {
        return '/admin/examinations/'.$this->f['exam'].'/classes/'.$this->f['class'].'/'.$operation;
    }

    protected function rosterPayload(string $action = 'prepare', array $changes = []): array
    {
        return array_replace(['action' => $action, 'expected_revision' => (int) DB::table('examinations')->where('id', $this->f['exam'])->value('revision'), 'roster_revision' => (int) DB::table('exam_classes')->where('id', $this->f['class'])->value('roster_revision'), 'reason' => 'Approved synthetic roster', 'confirmed' => 1], $changes);
    }

    protected function finalizeRoster(bool $schedule = true): void
    {
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        foreach ($schedule ? ExamSubject::where('exam_class_id', $this->f['class'])->orderBy('id')->get() : [] as $i => $subject) {
            if (! $subject->starts_at) {
                $this->post($this->workflowUrl('schedule'), ['expected_revision' => (int) DB::table('examinations')->where('id', $this->f['exam'])->value('revision'), 'schedule_revision' => 0, 'exam_subject_id' => $subject->id, 'starts_at' => '2026-07-15T'.(10 + $i).':00:00', 'ends_at' => '2026-07-15T'.(11 + $i).':00:00', 'reason' => 'Preliminary isolated schedule', 'confirmed' => 1])->assertRedirect();
            }
        }
        $this->post($this->workflowUrl(), $this->rosterPayload('finalize'))->assertRedirect();
    }
}
