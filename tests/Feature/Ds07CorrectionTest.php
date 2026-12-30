<?php

namespace Tests\Feature;

use App\Models\Mark;
use App\Models\ResultRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PublishedResultTestCase;

class Ds07CorrectionTest extends PublishedResultTestCase
{
    private function action(string $action): array
    {
        return $this->sourceScope($this->f['examSubject'], $this->f['cohort']) + [
            'action' => $action, 'reason' => 'Synthetic transcription correction', 'confirmed' => 1,
        ];
    }

    public function test_atomic_correction_seals_previous_ranks_and_requires_fresh_class_review(): void
    {
        $run = $this->verifiedRun();
        $url = '/admin/marks-entry';
        $request = $this->action('correct');
        $this->assertCount(2, $request['rows']);
        $this->postJson($url, array_replace($request, ['reason' => ' ']))->assertUnprocessable();
        $stale = $request;
        $stale['rows'][1]['expected_revision']++;
        $this->postJson($url, $stale)->assertConflict();
        $this->assertSame(8, Mark::where('status', 'Verified')->count());
        $this->assertNotNull($run->fresh()->verified_at);
        DB::unprepared("CREATE TRIGGER refuse_correction BEFORE UPDATE ON marks FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic failure after invalidation'");
        $this->postJson($url, $request)->assertStatus(500);
        DB::unprepared('DROP TRIGGER refuse_correction');
        $this->assertDatabaseMissing('audit_events', ['action' => 'results.invalidated']);
        $this->assertSame('Complete', $run->fresh()->status);
        $this->post($url, $request)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($url, $request)->assertConflict();
        $this->assertSame('Invalidated', $run->fresh()->status);
        $this->assertFalse((bool) $run->fresh()->rank_ready);
        $this->assertNull($run->fresh()->verified_at);
        $this->assertDatabaseHas('audit_events', ['action' => 'results.invalidated', 'reason' => $request['reason']]);
        $this->assertSame(2, Mark::where('status', 'Returned')->where('correction_authorized_by', $this->admin->id)->count());
        $this->postJson($url, $this->action('submit'))->assertConflict();
        $save = $this->sourceScope($this->f['examSubject'], $this->f['cohort']);
        foreach ($save['rows'] as &$row) {
            $row += ['theory_mark' => '82.00', 'practical_mark' => null, 'theory_absent' => false, 'practical_absent' => false];
        }
        unset($row);
        $this->post($url, $save + ['action' => 'save'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $this->action('submit'))->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $this->action('verify'))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(8, Mark::where('status', 'Verified')->whereNull('correction_authorized_by')->count());
        $this->post('/admin/results/process', $this->resultPayload(['request_key' => (string) Str::uuid()]))->assertRedirect()->assertSessionHasNoErrors();
        $next = ResultRun::where('status', 'Complete')->sole();
        $this->assertGreaterThan($run->source_revision, $next->source_revision);
        $this->assertNull($next->verified_at);
        $this->assertSame(4, $next->studentResults()->count());
    }

    public function test_publication_and_withdrawal_permanently_block_correction(): void
    {
        $run = $this->verifiedRun();
        $this->post('/admin/results/publication', $this->publicationPayload($run))->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson('/admin/marks-entry', $this->action('correct'))->assertConflict();
        $this->post('/admin/results/publication', $this->publicationPayload($run, ['action' => 'withdraw']))->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson('/admin/marks-entry', $this->action('correct'))->assertConflict();
        $this->assertSame(8, Mark::where('status','Verified')->count());
        $this->assertDatabaseMissing('audit_events',['action' => 'marks.correction_authorized']);
    }
}
