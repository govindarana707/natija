<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\ExamParticipant;
use App\Models\Mark;
use App\Services\Examinations\ExaminationScheduling;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationWorkflowTestCase;

class ExaminationSchedulingTest extends ExaminationWorkflowTestCase
{
    private function payload(array $changes = []): array
    {
        return array_replace(['expected_revision' => (int) DB::table('examinations')->where('id', $this->f['exam'])->value('revision'), 'schedule_revision' => (int) DB::table('exam_subjects')->where('id', $this->f['examSubject'])->value('schedule_revision'), 'exam_subject_id' => $this->f['examSubject'], 'starts_at' => '2026-07-01T10:00:00', 'ends_at' => '2026-07-01T11:00:00', 'location' => 'Synthetic hall', 'reason' => 'Approved schedule', 'confirmed' => 1], $changes);
    }

    public function test_kathmandu_schedule_conversion_and_shared_student_conflicts(): void
    {
        $this->finalizeRoster();
        $exam = DB::table('examinations')->insertGetId($this->examRow($this->f['session'], 'EXM000002', 'Second Exam'));
        $class = DB::table('exam_classes')->insertGetId($this->examClassRow($exam, $this->f['session'], $this->f['offering']));
        $subject = DB::table('exam_subjects')->insertGetId($this->examSubjectRow($class, $this->f['offering'], $this->f['subject']));
        $p = ExamParticipant::forceCreate(['exam_class_id' => $class, 'class_id' => $this->f['offering'], 'exam_id' => $exam, 'student_id' => $this->f['student'], 'enrollment_id' => $this->f['enrollment'], 'section_label' => $this->f['cohort'], 'reason' => 'Synthetic roster', 'identity_snapshot' => ['student_code' => 'ST000001', 'full_name' => 'Synthetic Student'], 'recorded_by' => $this->admin->id]);
        Mark::forceCreate(['participant_id' => $p->id, 'exam_class_id' => $class, 'class_id' => $this->f['offering'], 'section_label' => $this->f['cohort'], 'exam_subject_id' => $subject]);
        DB::table('exam_classes')->where('id', $class)->update(['roster_confirmed_by' => $this->admin->id, 'roster_confirmed_at' => now()]);
        DB::table('exam_subjects')->where('id', $subject)->update(['schedule_revision' => 1, 'starts_at' => '2026-07-01 04:15:00', 'ends_at' => '2026-07-01 05:15:00']);
        $this->postJson($this->workflowUrl('schedule'), $this->payload())->assertUnprocessable();
        $this->post($this->workflowUrl('schedule'), $this->payload(['starts_at' => '2026-07-01T09:00:00', 'ends_at' => '2026-07-01T10:00:00']))->assertRedirect();
        $this->assertDatabaseHas('exam_subjects', ['id' => $this->f['examSubject'], 'starts_at' => '2026-07-01 03:15:00', 'ends_at' => '2026-07-01 04:15:00', 'location' => 'Synthetic hall']);
        $this->get($this->workflowUrl('workflow'))->assertOk()->assertSee('09:00:00');
        $this->assertSame('Updated subject examination schedule.', AuditEvent::where('action', 'exam.schedule_saved')->latest('id')->firstOrFail()->after_data['reason']);
    }

    public function test_student_lock_serializes_conflict_sensitive_mutations(): void
    {
        $this->finalizeRoster();
        $c = config('database.connections.academic_testing');
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'], $c['username'], $c['password']);
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM students WHERE id='.(int) $this->f['student'].' FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        try {
            app(ExaminationScheduling::class)->save($this->admin->id, 1, $this->f['exam'], $this->f['class'], $this->payload());
            $this->fail('Expected student lock contention');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            $pdo->rollBack();
        }
        $this->assertSame(1, DB::table('exam_subjects')->whereNotNull('starts_at')->count());
        $this->post($this->workflowUrl('schedule'), $this->payload())->assertRedirect();
    }

    public function test_schedule_readiness_dates_versions_authorization_and_rollback(): void
    {
        $this->postJson($this->workflowUrl('schedule'), $this->payload())->assertConflict();
        $this->finalizeRoster();
        foreach ([['starts_at' => '2026-06-30T23:00:00'], ['ends_at' => '2026-07-16T00:00:00'], ['ends_at' => '2026-07-01T09:00:00'], ['location' => str_repeat('x', 151)], ['status' => 'Scheduled']] as $change) {
            $this->postJson($this->workflowUrl('schedule'), $this->payload($change))->assertUnprocessable();
        }
        $this->postJson($this->workflowUrl('schedule'), $this->payload(['expected_revision' => 999]))->assertConflict();
        DB::unprepared("CREATE TRIGGER reject_schedule_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic schedule audit failure'");
        $this->postJson($this->workflowUrl('schedule'), $this->payload())->assertStatus(500);
        $this->assertSame(1, DB::table('exam_subjects')->whereNotNull('starts_at')->count());
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->postJson($this->workflowUrl('schedule'), $this->payload())->assertForbidden();
    }
}
