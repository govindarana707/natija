<?php

namespace Tests\Feature;

use App\Models\ExamClass;
use App\Models\Session;
use App\Models\StudentResult;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\ResultWorkflowTestCase;

class ResultVerificationTest extends ResultWorkflowTestCase
{
    private function processed(): ExamClass
    {
        $this->prepareResultSource();
        $this->openProcessing();
        $this->post('/admin/results/process', $this->resultPayload())->assertRedirect();

        return ExamClass::findOrFail($this->f['class']);
    }

    private function verification(array $changes = []): array
    {
        $data = $this->resultPayload();
        unset($data['request_key']);

        return array_replace($data + ['reason' => 'Separate exact-source result review'], $changes);
    }

    public function test_separate_admin_verification_is_current_once_only_and_never_publishes(): void
    {
        $class = $this->processed();
        $this->assertNull($class->verified_at);
        $this->post('/admin/results/'.$class->result_generation.'/verify', $this->verification())->assertRedirect();
        $this->assertSame($this->admin->id, $class->fresh()->verified_by);
        $this->assertSame($class->source_revision, $class->fresh()->verified_source_revision);
        $this->postJson('/admin/results/'.$class->result_generation.'/verify', $this->verification(['source_revision' => 999]))->assertConflict();
        $this->assertSame(1, DB::table('audit_events')->where('action', 'results.verified')->count());
        $this->assertSame(0, ExamClass::whereNotNull('published_at')->count());
        $this->assertSame(0, DB::table('student_results')->whereNotNull('lookup_digest')->count());
        $this->assertSame(0, Session::whereNotNull('grant_result_id')->count());
        $before = StudentResult::first()->document()['identity'];
        $this->assertSame('2010-01-01', $before['dob']);
        $this->assertNotEmpty($before['symbol']);
    }

    public function test_stale_sources_confirmation_and_roles_prevent_verification(): void
    {
        $class = $this->processed();
        $this->postJson('/admin/results/'.$class->result_generation.'/verify', $this->verification(['reason' => '']))->assertUnprocessable();
        $this->postJson('/admin/results/'.$class->result_generation.'/verify', $this->verification(['confirmed' => 0]))->assertUnprocessable();
        $this->rejected(fn () => DB::table('exam_classes')->where('id', $this->f['class'])->increment('source_revision'), 1644, 'Frozen class source');
        $this->postJson('/admin/results/'.$class->result_generation.'/verify', $this->verification(['source_revision' => 999]))->assertConflict();
        $this->assertNull($class->fresh()->verified_at);
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->postJson('/admin/results/'.$class->result_generation.'/verify', $this->verification())->assertForbidden();
    }

    public function test_verification_audit_failure_rolls_back_metadata_and_preserves_outputs(): void
    {
        $class = $this->processed();
        $revision = $this->examRevision();
        $snapshot = StudentResult::first()->toArray();
        DB::unprepared("CREATE TRIGGER reject_result_verification_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic verification audit failure'");
        $data = $this->verification();
        $this->postJson('/admin/results/'.$class->result_generation.'/verify', $data)->assertStatus(500);
        $this->assertNull($class->fresh()->verified_at);
        $this->assertSame($revision, $this->examRevision());
        $this->assertSame($snapshot, StudentResult::first()->toArray());
        DB::unprepared('DROP TRIGGER reject_result_verification_audit');
        $this->post('/admin/results/'.$class->result_generation.'/verify', $data)->assertRedirect();
    }
}
