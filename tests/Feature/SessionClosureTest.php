<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ExaminationWorkflowTestCase;

class SessionClosureTest extends ExaminationWorkflowTestCase
{
    public function test_period_end_unresolved_exam_and_active_enrollment_block_closure(): void
    {
        $id = $this->f['session'];
        DB::table('academic_sessions')->where('id', $id)->update(['status' => 'Active']);
        $data = ['expected_updated_at' => DB::table('academic_sessions')->where('id', $id)->value('updated_at'), 'reason' => 'Reviewed session closure', 'confirmed' => 1];
        $url = '/admin/academic-sessions/'.$id.'/close';
        $this->post($url, $data)->assertConflict();
        $this->travelTo(CarbonImmutable::parse('2027-04-14 00:00:00', 'UTC'));
        $this->post($url, $data)->assertConflict();
        DB::table('enrollments')->where('id', $this->f['enrollment'])->update(['status' => 'Completed', 'ends_on' => '2027-04-13']);
        $this->post($url, $data)->assertConflict();
        $this->assertDatabaseHas('academic_sessions', ['id' => $id, 'status' => 'Active']);
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->post($url, $data)->assertForbidden();
    }

    public function test_resolved_empty_session_closure_stale_token_and_audit_rollback(): void
    {
        $id = $this->academicSession('2082');
        DB::table('academic_sessions')->where('id', $id)->update(['status' => 'Active', 'starts_on' => '2025-01-01', 'ends_on' => '2025-12-31']);
        $data = ['expected_updated_at' => DB::table('academic_sessions')->where('id', $id)->value('updated_at'), 'reason' => 'Explicit closure of empty academic period', 'confirmed' => 1];
        $url = '/admin/academic-sessions/'.$id.'/close';
        $this->post($url, array_replace($data, ['expected_updated_at' => 'stale']))->assertConflict();
        DB::unprepared("CREATE TRIGGER test_session_audit_failure BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='session rollback'");
        $this->post($url, $data)->assertServerError();
        $this->assertDatabaseHas('academic_sessions', ['id' => $id, 'status' => 'Active']);
        DB::unprepared('DROP TRIGGER test_session_audit_failure');
        $this->post($url, $data)->assertRedirect();
        $this->assertDatabaseHas('academic_sessions', ['id' => $id, 'status' => 'Completed']);
        $this->post($url, $data)->assertForbidden();
    }
}
