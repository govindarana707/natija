<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Models\ResultAccessGrant;
use App\Services\Results\PublicResultAccess;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublishedResultTestCase;

class TerminalExaminationTest extends PublishedResultTestCase
{
    public function test_completion_archival_backup_and_exceptional_withdrawal_preserve_history(): void
    {
        $run = $this->verifiedRun();
        $url = '/admin/examinations/'.$this->f['exam'].'/transition';
        $transition = fn ($target, $extra = []) => $this->post($url, ['target' => $target, 'expected_revision' => $this->examRevision(), 'confirmed' => 1, 'reason' => 'Explicit reviewed lifecycle'] + $extra);
        $transition('Completed')->assertConflict();
        $this->post('/admin/results/publication', $this->publicationPayload($run))->assertRedirect();
        $result = $run->studentResults()->with('participant.student', 'participant.currentSymbol')->firstOrFail();
        $tuple = ['code' => 'EXM000002', 'symbol' => $result->identity_snapshot['symbol'], 'dob' => $result->participant->student->dob->toDateString()];
        DB::table('sessions')->insert(['id' => 'terminal-session', 'payload' => '', 'last_activity' => time()]);
        $token = app(PublicResultAccess::class)->issue('terminal-session', $tuple);
        $transition('Completed')->assertRedirect();
        $this->assertSame('Completed', Examination::find($this->f['exam'])->status);
        $transition('Archived', ['backup_confirmed' => 1, 'backup_reference' => 'TEST-ARCHIVE-1'])->assertConflict();
        DB::table('academic_sessions')->where('id', $this->f['session'])->update(['status' => 'Completed']);
        $transition('Archived')->assertSessionHasErrors('backup_confirmed');
        $transition('Archived', ['backup_confirmed' => 1, 'backup_reference' => 'TEST-ARCHIVE-1'])->assertRedirect();
        $this->assertSame('Archived', Examination::find($this->f['exam'])->status);
        $this->get('/admin/results?exam_id='.$this->f['exam'].'&exam_class_id='.$this->f['class'].'&run_id='.$run->id)->assertOk()->assertSee('Exceptional withdrawal category');
        $this->assertNotEmpty(app(PublicResultAccess::class)->view('terminal-session', $token));
        $data = $this->publicationPayload($run, ['action' => 'withdraw']);
        unset($data['backup_confirmed'],$data['backup_reference']);
        $this->post('/admin/results/publication', $data)->assertUnprocessable();
        $data['withdrawal_category'] = 'privacy';
        $this->post('/admin/results/publication', $data)->assertRedirect();
        $this->assertNotNull(ResultAccessGrant::sole()->revoked_at);
        $this->assertSame('Archived', Examination::find($this->f['exam'])->status);
        $this->assertDatabaseCount('publications', 1);
        $this->assertDatabaseCount('result_runs', 1);
        $this->post('/admin/results/publication', $this->publicationPayload($run))->assertConflict();
    }

    public function test_completion_stale_source_and_audit_failure_are_atomic(): void
    {
        $run = $this->verifiedRun();
        $this->post('/admin/results/publication', $this->publicationPayload($run))->assertRedirect();
        $url = '/admin/examinations/'.$this->f['exam'].'/transition';
        $data = ['target' => 'Completed', 'expected_revision' => $this->examRevision(), 'confirmed' => 1, 'reason' => 'Explicit completion'];
        DB::table('exam_classes')->where('id', $this->f['class'])->increment('source_revision');
        $this->post($url, $data)->assertConflict();
        DB::table('exam_classes')->where('id', $this->f['class'])->decrement('source_revision');
        DB::unprepared("CREATE TRIGGER test_terminal_audit_failure BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='terminal rollback'");
        $this->post($url, $data)->assertServerError();
        $this->assertSame('Processing', Examination::find($this->f['exam'])->status);
        $this->assertSame($data['expected_revision'], $this->examRevision());
    }
}
