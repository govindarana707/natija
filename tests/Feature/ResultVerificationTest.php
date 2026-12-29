<?php

namespace Tests\Feature;

use App\Models\ResultRun;
use App\Models\StudentResult;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ResultWorkflowTestCase;

class ResultVerificationTest extends ResultWorkflowTestCase
{
    private function processed(): ResultRun
    {
        $this->prepareResultSource();
        $this->openProcessing();
        $this->post('/admin/results/process', $this->resultPayload())->assertRedirect();

        return ResultRun::sole();
    }

    private function verification(array $changes = []): array
    {
        $data = $this->resultPayload();
        unset($data['request_key']);

        return array_replace($data + ['reason' => 'Separate exact-source result review'], $changes);
    }

    public function test_separate_admin_verification_is_current_once_only_and_never_publishes(): void
    {
        $run = $this->processed();
        $this->assertNull($run->verified_at);
        $this->post('/admin/results/'.$run->id.'/verify', $this->verification())->assertRedirect();
        $this->assertSame($this->admin->id, $run->fresh()->verified_by);
        $this->assertSame($run->source_revision, $run->fresh()->verified_source_revision);
        $this->postJson('/admin/results/'.$run->id.'/verify', $this->verification())->assertConflict();
        $this->assertSame(1, DB::table('audit_events')->where('action', 'results.verified')->count());
        $this->assertDatabaseCount('publications', 0);
        $this->assertDatabaseCount('result_lookup_keys', 0);
        $this->assertDatabaseCount('result_access_grants', 0);
        $before = StudentResult::first()->identity_snapshot;
        $this->assertSame('2010-01-01', $before['dob']);
        $this->assertNotEmpty($before['symbol']);
    }

    public function test_stale_sources_confirmation_and_roles_prevent_verification(): void
    {
        $run = $this->processed();
        $this->postJson('/admin/results/'.$run->id.'/verify', $this->verification(['reason' => '']))->assertUnprocessable();
        $this->postJson('/admin/results/'.$run->id.'/verify', $this->verification(['confirmed' => 0]))->assertUnprocessable();
        DB::table('exam_classes')->where('id', $this->f['class'])->increment('source_revision');
        $this->postJson('/admin/results/'.$run->id.'/verify', $this->verification())->assertConflict();
        $this->assertNull($run->fresh()->verified_at);
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->postJson('/admin/results/'.$run->id.'/verify', $this->verification())->assertForbidden();
    }

    public function test_verification_audit_failure_rolls_back_metadata_and_preserves_outputs(): void
    {
        $run = $this->processed();
        $revision = $this->examRevision();
        $snapshot = StudentResult::first()->toArray();
        DB::unprepared("CREATE TRIGGER reject_result_verification_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic verification audit failure'");
        $data = $this->verification();
        $this->postJson('/admin/results/'.$run->id.'/verify', $data)->assertStatus(500);
        $this->assertNull($run->fresh()->verified_at);
        $this->assertSame($revision, $this->examRevision());
        $this->assertSame($snapshot, StudentResult::first()->toArray());
        DB::unprepared('DROP TRIGGER reject_result_verification_audit');
        $this->post('/admin/results/'.$run->id.'/verify', $data)->assertRedirect();
    }
}
