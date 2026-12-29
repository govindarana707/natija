<?php

namespace Tests\Feature;

use App\Models\MarksBatch;
use App\Models\MarksEntry;
use App\Models\MarksSubmission;
use App\Models\TeacherAssignment;
use App\Services\Teachers\AssignmentLifecycle;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\MarksWorkflowTestCase;

class AssignmentMarksReadinessTest extends MarksWorkflowTestCase
{
    private function fixture(): array
    {
        DB::table('academic_sessions')->where('id', $this->f['session'])->update(['status' => 'Active']);
        [$user,$assignment] = $this->assignedTeacher();
        $replacement = CombinedTeacherFixtures::account(['name' => 'Synthetic Replacement', 'username' => 'next.teacher', 'password' => 'synthetic-password', 'role' => 'Teacher', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $teacher = CombinedTeacherFixtures::create($assignment->teacher->only(['full_name', 'gender', 'dob', 'phone', 'address', 'qualification', 'designation', 'joining_date']) + ['teacher_code' => 'TCH0002', 'user_id' => $replacement->id]);

        return [$user, $assignment, $replacement, $teacher];
    }

    private function data(TeacherAssignment $row, string $action = 'end', ?int $replacement = null): array
    {
        $data = ['action' => $action, 'expected_updated_at' => $row->updated_at->format('Y-m-d H:i:s.u'), 'reason' => 'Explicit synthetic handoff', 'confirmed' => 1];
        if ($replacement) {
            $data['replacement_teacher_user_id'] = $replacement;
        }

        return $data;
    }

    private function admin(): void
    {
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
    }

    private function url(TeacherAssignment $row): string
    {
        return '/admin/teacher-assignments/'.$row->id.'/lifecycle';
    }

    public function test_pending_draft_handoff_preserves_authorship_and_has_no_gap_or_overlap(): void
    {
        [$original,$row,$replacement,$teacher] = $this->fixture();
        $this->post($this->marksUrl(true), $this->draft(['theory_mark' => '40.00', 'practical_mark' => '10.00']))->assertRedirect();
        $this->admin();
        $this->postJson($this->url($row), $this->data($row))->assertUnprocessable();
        $this->post($this->url($row), $this->data($row, 'reassign', $teacher->id))->assertRedirect();
        $next = TeacherAssignment::where('status', 'Active')->sole();
        $this->assertSame($row->fresh()->ends_at->format('Y-m-d H:i:s.u'), $next->starts_at->format('Y-m-d H:i:s.u'));
        $this->assertSame($original->id, MarksEntry::sole()->created_by);
        $this->assertSame($row->id, MarksEntry::sole()->created_assignment_id);
        $this->actingAs($original)->withSession(['staff_auth_version' => 1]);
        $this->postJson($this->marksUrl(true), $this->draft())->assertForbidden();
        $this->actingAs($replacement)->withSession(['staff_auth_version' => 1]);
        $this->post($this->marksUrl(true), $this->draft(['theory_mark' => '41.00', 'practical_mark' => '10.00']))->assertRedirect();
        $this->assertSame($replacement->id, MarksEntry::sole()->last_modified_by);
        $this->post($this->marksUrl(true), $this->marksScope() + ['action' => 'submit', 'confirmed' => 1])->assertRedirect();
        $this->admin();
        $this->post($this->marksUrl(), $this->marksScope() + ['action' => 'verify', 'submission_id' => MarksSubmission::sole()->id, 'reason' => 'Reviewed fixture', 'confirmed' => 1])->assertRedirect();
        $this->post($this->url($next), $this->data($next->fresh()))->assertRedirect();
        $this->assertSame('Verified', MarksBatch::sole()->status);
    }

    public function test_other_subject_pending_does_not_block_ending_but_processed_scope_does(): void
    {
        [$user,$row] = $this->fixture();
        $this->post($this->marksUrl(true), $this->draft(['practical_mark' => '10.00']))->assertRedirect();
        $this->post($this->marksUrl(true), $this->marksScope() + ['action' => 'submit', 'confirmed' => 1])->assertRedirect();
        $other = $this->subjectOffering($this->f['offering'], 'OTHER', 'Compulsory');
        $subject = DB::table('exam_subjects')->insertGetId($this->examSubjectRow($this->f['class'], $this->f['offering'], $other));
        MarksBatch::forceCreate(['exam_subject_id' => $subject, 'exam_class_id' => $this->f['class'], 'class_offering_id' => $this->f['offering'], 'cohort_id' => $this->f['cohort'], 'status' => 'Pending']);
        $this->admin();
        $this->post($this->url($row), $this->data($row))->assertRedirect();
        $this->assertDatabaseHas('marks_batches', ['exam_subject_id' => $subject, 'status' => 'Pending']);
        $row2 = TeacherAssignment::forceCreate($row->only(['teacher_user_id', 'class_offering_id', 'cohort_id', 'subject_offering_id', 'reason', 'assigned_by']) + ['status' => 'Active', 'starts_at' => now()->subSecond(), 'ends_at' => now()->addDay()]);
        DB::table('result_runs')->insert(['exam_class_id' => $this->f['class'], 'run_no' => 1, 'source_revision' => 1, 'configuration_revision' => 1, 'roster_revision' => 1, 'grading_policy_id' => DB::table('exam_classes')->where('id', $this->f['class'])->value('grading_policy_id'), 'calculation_version' => 'synthetic-v1', 'request_key' => '00000000-0000-4000-8000-000000000001', 'school_snapshot' => '{}', 'policy_snapshot' => '{}', 'input_manifest' => '{}', 'processed_by' => $this->admin->id]);
        $this->postJson($this->url($row2), $this->data($row2))->assertConflict();
        $this->assertSame('Active', $row2->fresh()->status);
    }

    public function test_replacement_eligibility_lock_contention_rollback_and_role_guards(): void
    {
        [$user,$row,$replacement,$teacher] = $this->fixture();
        $this->postJson($this->url($row), $this->data($row, 'reassign', $teacher->id))->assertForbidden();
        $this->admin();
        $teacher->employment_status = 'OnLeave';
        $teacher->save();
        $this->postJson($this->url($row), $this->data($row, 'reassign', $teacher->id))->assertUnprocessable();
        $teacher->employment_status = 'Active';
        $teacher->save();
        $c = config('database.connections.academic_testing');
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'], $c['username'], $c['password']);
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM teacher_assignments WHERE id='.(int) $row->id.' FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        try {
            app(AssignmentLifecycle::class)->change($this->admin->id, 1, $row->id, $this->data($row, 'reassign', $teacher->id));
            $this->fail('Expected assignment lock');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            $pdo->rollBack();
        }
        DB::unprepared("CREATE TRIGGER reject_assignment_handoff_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic handoff audit failure'");
        $this->postJson($this->url($row), $this->data($row, 'reassign', $teacher->id))->assertStatus(500);
        $this->assertSame('Active', $row->fresh()->status);
        $this->assertDatabaseCount('teacher_assignments', 1);
        DB::unprepared('DROP TRIGGER reject_assignment_handoff_audit');
        $this->post($this->url($row), $this->data($row, 'reassign', $teacher->id))->assertRedirect();
        $this->postJson($this->url($row), $this->data($row, 'reassign', $teacher->id))->assertConflict();
    }
}
