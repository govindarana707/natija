<?php

namespace Tests\Support;

use App\Models\ExamSubject;
use App\Models\SchoolProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

abstract class ExaminationWorkflowTestCase extends MarksDatabaseTestCase
{
    protected User $admin;

    protected array $f;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_001000_create_marks_submissions_and_snapshots.php', '2026_12_22_001100_create_result_runs.php', '2026_12_22_001200_create_student_and_subject_results.php', '2026_12_22_001300_create_publications_and_current_pointer.php', '2026_12_22_001400_create_result_access_security.php', '2026_12_22_001600_create_audit_events.php', '2026_12_23_000100_add_temporary_password_expiry_to_users.php', '2026_12_28_000100_add_optional_zero_confirmation.php'] as $file) {
            $this->migrateFile($file);
        }
        $this->withoutVite();
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'workflow.admin', 'password' => 'synthetic-password', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $session = $this->academicSession();
        [$offering,$cohort] = $this->scope($session);
        $exam = DB::table('examinations')->insertGetId($this->examRow($session));
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $session, $offering));
        $subject = $this->subjectOffering($offering, 'COMP-9', 'Compulsory');
        $examSubject = DB::table('exam_subjects')->insertGetId($this->examSubjectRow($class, $offering, $subject));
        $student = $this->student();
        $enrollment = DB::table('enrollments')->insertGetId($this->enrollmentRow($session, $offering, $cohort, $student, $this->admin->id) + ['status' => 'Active']);
        $this->f = compact('session', 'offering', 'cohort', 'exam', 'class', 'subject', 'examSubject', 'student', 'enrollment');
        $this->migrateFile('2026_12_29_010000_merge_teacher_profiles_into_users.php');
        $this->migrateFile('2026_12_29_010100_retire_legacy_teachers.php');
    }

    protected function workflowUrl(string $operation = 'roster'): string
    {
        return '/admin/examinations/'.$this->f['exam'].'/classes/'.$this->f['class'].'/'.$operation;
    }

    protected function rosterPayload(string $action = 'prepare', array $changes = []): array
    {
        return array_replace(['action' => $action, 'expected_revision' => (int) DB::table('examinations')->where('id', $this->f['exam'])->value('revision'), 'roster_revision' => (int) DB::table('exam_classes')->where('id', $this->f['class'])->value('roster_revision'), 'reason' => 'Approved synthetic roster', 'confirmed' => 1], $changes);
    }

    protected function finalizeRoster(): void
    {
        $this->post($this->workflowUrl(), $this->rosterPayload())->assertRedirect();
        foreach (ExamSubject::where('exam_class_id', $this->f['class'])->orderBy('id')->get() as $i => $subject) {
            if (! $subject->schedule) {
                $this->post($this->workflowUrl('schedule'), ['expected_revision' => (int) DB::table('examinations')->where('id', $this->f['exam'])->value('revision'), 'schedule_revision' => 0, 'exam_subject_id' => $subject->id, 'starts_at' => '2026-07-15T'.(10 + $i).':00:00', 'ends_at' => '2026-07-15T'.(11 + $i).':00:00', 'reason' => 'Preliminary isolated schedule', 'confirmed' => 1])->assertRedirect();
            }
        }
        $this->post($this->workflowUrl(), $this->rosterPayload('finalize'))->assertRedirect();
    }
}
