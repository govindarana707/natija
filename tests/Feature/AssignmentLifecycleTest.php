<?php

namespace Tests\Feature;

use App\Models\TeacherAssignment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\TeacherManagementTestCase;

class AssignmentLifecycleTest extends TeacherManagementTestCase
{
    private function assignment(): TeacherAssignment
    {
        $this->travelTo(CarbonImmutable::parse('2026-05-15 00:00:00', 'UTC'));
        $session = $this->academicSession();
        DB::table('academic_sessions')->where('id', $session)->update(['status' => 'Active']);
        [$offering,$cohort] = $this->scope($session);

        return TeacherAssignment::forceCreate(['teacher_user_id' => $this->officialTeacher()->id, 'class_id' => $offering, 'section_label' => $cohort, 'subject_id' => $this->subject($offering), 'status' => 'Planned', 'starts_at' => '2026-05-01', 'ends_at' => '2026-06-01', 'reason' => 'Original reason', 'assigned_by' => $this->admin->id]);
    }

    private function payload(TeacherAssignment $row, string $action = 'activate'): array
    {
        return ['action' => $action, 'reason' => 'Confirmed synthetic action', 'confirmed' => 1, 'expected_updated_at' => $row->updated_at->format('Y-m-d H:i:s.u')] + ($action === 'reassign' ? ['replacement_teacher_user_id' => $row->teacher_user_id] : []);
    }

    public function test_explicit_activation_preserves_scope_and_history_and_defers_ending(): void
    {
        $row = $this->assignment();
        $this->get('/admin/teacher-assignments')->assertOk()->assertSee('Cancel Planned');
        $this->post('/admin/teacher-assignments/'.$row->id.'/lifecycle', $this->payload($row))->assertRedirect();
        $this->assertSame('Active', $row->fresh()->status);
        $this->assertSame('Original reason', $row->fresh()->reason);
        $this->assertDatabaseHas('audit_events', ['action' => 'teacher.assignment_activate']);
        $url = '/admin/teacher-assignments/'.$row->id.'/lifecycle';
        $this->postJson($url, $this->payload($row->fresh(), 'cancel'))->assertConflict();
        $this->postJson($url, $this->payload($row->fresh(), 'reassign'))->assertUnprocessable();
        $this->post($url, $this->payload($row->fresh(), 'end'))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Ended', $row->fresh()->status);
        $this->assertSame($row->teacher_user_id, $row->fresh()->teacher_user_id);
        $this->postJson($url, $this->payload($row->fresh(), 'activate'))->assertConflict();
    }

    public function test_ineligible_scopes_dates_overlaps_staleness_and_roles_fail_closed(): void
    {
        $row = $this->assignment();
        $url = '/admin/teacher-assignments/'.$row->id.'/lifecycle';
        $this->postJson($url, array_replace($this->payload($row), ['expected_updated_at' => '2026-01-01 00:00:00.000000']))->assertConflict();
        DB::table('classes')->where('id', $row->class_id)->update(['status' => 'Closed', 'revision' => 2]);
        $this->postJson($url, $this->payload($row))->assertUnprocessable();
        DB::table('classes')->where('id', $row->class_id)->update(['status' => 'Active', 'revision' => 3]);
        $row->ends_at = '2026-05-14';
        $row->save();
        $this->postJson($url, $this->payload($row))->assertUnprocessable();
        $row->ends_at = '2026-06-01';
        $row->save();
        TeacherAssignment::forceCreate(array_merge($row->only(['teacher_user_id', 'class_id', 'section_label', 'subject_id', 'starts_at', 'ends_at', 'reason', 'assigned_by']), ['status' => 'Planned']));
        $this->postJson($url, $this->payload($row))->assertUnprocessable();
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->postJson($url, $this->payload($row))->assertForbidden();
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_reasoned_planned_cancellation_is_atomic_and_terminal(): void
    {
        $row = $this->assignment();
        $url = '/admin/teacher-assignments/'.$row->id.'/lifecycle';
        $this->postJson($url, array_replace($this->payload($row, 'cancel'), ['confirmed' => 0]))->assertUnprocessable();
        DB::unprepared("CREATE TRIGGER reject_lifecycle_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic lifecycle audit failure'");
        $this->postJson($url, $this->payload($row, 'cancel'))->assertStatus(500);
        $this->assertSame('Planned', $row->fresh()->status);
        DB::unprepared('DROP TRIGGER reject_lifecycle_audit');
        $this->post($url, $this->payload($row, 'cancel'))->assertRedirect();
        $this->assertSame('Cancelled', $row->fresh()->status);
        $this->postJson($url, $this->payload($row->fresh()))->assertConflict();
        $this->assertDatabaseCount('teacher_assignments', 1);
    }
}
