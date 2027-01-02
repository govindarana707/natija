<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Models\Session;
use App\Services\Results\PublicResultAccess;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublishedResultTestCase;

class TerminalExaminationTest extends PublishedResultTestCase
{
    public function test_processing_action_tracks_verified_marks_and_publication(): void
    {
        $this->prepareResultSource();
        $overview = '/admin/examinations/'.$this->f['exam'];
        $this->get($overview)->assertOk()->assertSee('Start Processing')->assertDontSee('Complete Examination');
        $this->post($overview.'/transition', [
            'target' => 'Processing', 'expected_revision' => $this->examRevision(), 'reason' => 'Untrusted client text',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_events', [
            'action' => 'exam.transitioned', 'after_data->to' => 'Processing',
            'after_data->reason' => 'Start Processing requested by administrator. Readiness checks passed.',
        ]);
        $this->get($overview)->assertOk()->assertDontSee('Complete Examination')->assertSee('publication');
    }

    public function test_completion_archival_backup_and_exceptional_withdrawal_preserve_history(): void
    {
        $run = $this->verifiedRun();
        $url = '/admin/examinations/'.$this->f['exam'].'/transition';
        $transition = fn ($target, $extra = []) => $this->post($url, ['target' => $target, 'expected_revision' => $this->examRevision()] + $extra);
        $transition('Completed')->assertConflict();
        $this->post('/admin/results/publication', $this->publicationPayload($run))->assertRedirect();
        $result = $run->studentResults()->with('participant.student')->firstOrFail();
        $tuple = ['code' => 'EXM000002', 'symbol' => $result->document()['identity']['symbol'], 'dob' => $result->participant->student->dob->toDateString()];
        DB::table('sessions')->insert(['id' => 'terminal-session', 'payload' => '', 'last_activity' => time()]);
        $token = app(PublicResultAccess::class)->issue('terminal-session', $tuple);
        $overview = '/admin/examinations/'.$this->f['exam'];
        $this->get($overview)->assertOk()->assertSee('Complete Examination');
        $transition('Completed')->assertRedirect();
        $this->get($overview)->assertOk()->assertSee('before archival')->assertDontSee('Archive Examination');
        $this->assertSame('Completed', Examination::find($this->f['exam'])->status);
        $transition('Archived', ['backup_confirmed' => 1, 'backup_reference' => 'TEST-ARCHIVE-1'])->assertConflict();
        DB::table('academic_sessions')->where('id', $this->f['session'])->update(['status' => 'Completed']);
        $this->get($overview)->assertOk()->assertSee('Archive Examination')->assertSee('name="backup_reference"', false)
            ->assertDontSee('type="checkbox"', false);
        $transition('Archived', ['backup_confirmed' => 1, 'backup_reference' => 'invalid reference'])->assertSessionHasErrors('backup_reference');
        $transition('Archived')->assertSessionHasErrors('backup_confirmed');
        $transition('Archived', ['backup_confirmed' => 1, 'backup_reference' => 'TEST-ARCHIVE-1'])->assertRedirect();
        $this->get($overview)->assertOk()->assertDontSee('Archive Examination')->assertDontSee('name="target"', false);
        $this->assertDatabaseHas('audit_events', ['action' => 'exam.transitioned', 'after_data->backup_reference' => 'TEST-ARCHIVE-1']);
        $this->assertSame('Archived', Examination::find($this->f['exam'])->status);
        $this->get('/admin/results?exam_id='.$this->f['exam'].'&exam_class_id='.$this->f['class'].'&result_generation='.$run->result_generation)->assertOk()->assertSee('Withdrawal category');
        $this->assertNotEmpty(app(PublicResultAccess::class)->view('terminal-session', $token));
        $data = $this->publicationPayload($run, ['action' => 'withdraw']);
        unset($data['backup_confirmed'],$data['backup_reference']);
        $this->post('/admin/results/publication', $data)->assertUnprocessable();
        $data['withdrawal_category'] = 'privacy';
        $this->post('/admin/results/publication', $data)->assertRedirect();
        $this->assertSame(0, Session::whereNotNull('grant_result_id')->count());
        $this->assertSame('Archived', Examination::find($this->f['exam'])->status);
        $this->assertSame(1, DB::table('exam_classes')->whereNotNull('published_at')->count());
        $this->assertSame(1, (int) DB::table('exam_classes')->sum('result_generation'));
        $this->post('/admin/results/publication', $this->publicationPayload($run))->assertConflict();
    }

    public function test_completion_stale_source_and_audit_failure_are_atomic(): void
    {
        $run = $this->verifiedRun();
        $this->post('/admin/results/publication', $this->publicationPayload($run))->assertRedirect();
        $url = '/admin/examinations/'.$this->f['exam'].'/transition';
        $data = ['target' => 'Completed', 'expected_revision' => $this->examRevision()];
        $this->rejected(fn () => DB::table('exam_classes')->where('id', $this->f['class'])->increment('source_revision'), 1644, 'Frozen class source');
        $this->postJson($url, array_replace($data, ['expected_revision' => 999]))->assertConflict();
        DB::unprepared("CREATE TRIGGER test_terminal_audit_failure BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='terminal rollback'");
        $this->post($url, $data)->assertServerError();
        $this->assertSame('Processing', Examination::find($this->f['exam'])->status);
        $this->assertSame($data['expected_revision'], $this->examRevision());
    }
}
