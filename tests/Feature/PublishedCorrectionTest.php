<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Session;
use App\Models\StudentResult;
use App\Services\Results\LookupIndex;
use App\Services\Results\PublicResultAccess;
use App\Services\Results\ResultDocument;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\PublishedResultTestCase;

class PublishedCorrectionTest extends PublishedResultTestCase
{
    private function published(): array
    {
        $class = $this->verifiedRun();
        $this->post('/admin/results/publication', $this->publicationPayload($class))->assertRedirect();
        $class->refresh();
        $mark = $class->marks()->where('exam_subject_id', $this->resultSubjects[0])->where('theory_mark', 90)->orderBy('id')->firstOrFail();

        return [$class, $mark, '/admin/marks-entry/'.$mark->id.'/correction', [
            'exam_revision' => $class->examination->revision, 'mark_revision' => $mark->revision,
            'class_revision' => $class->revision, 'theory_mark' => '40.00', 'reason' => 'Transfer error on verified script',
        ]];
    }

    private function confirmation($preview): array
    {
        return ['token' => $preview->assertOk()->viewData('token'), 'confirmed' => 1,
            'backup_confirmed' => 1, 'backup_reference' => 'NEW-TEST-001'];
    }

    public function test_review_and_atomic_republication_of_tied_class(): void
    {
        [$class, $mark, $url, $data] = $this->published();
        $this->assertCount(19, DB::select('SHOW TABLES'));
        $this->get('/admin/marks-entry?exam_subject_id='.$mark->exam_subject_id.'&section_label=A')->assertOk()->assertSee('Edit Marks');
        $this->get($url)->assertOk()->assertSee('Correction reason');
        $old = $class->studentResults()->where('participant_id', $mark->participant_id)->sole();
        $tie = $class->studentResults()->whereKeyNot($old->id)->where('rank_number', $old->rank_number)->sole();
        $third = $class->studentResults()->where('rank_number', 3)->sole();
        $tuple = app(LookupIndex::class)->canonical('EXM000002', $old->document()['identity']['symbol'], '2010-01-01');
        DB::table('sessions')->insert(['id' => 'old-grant', 'payload' => '', 'last_activity' => time()]);
        $access = app(PublicResultAccess::class);
        $token = $access->issue('old-grant', $tuple);
        $preview = $this->post($url.'/preview', $data)->assertOk()->assertSee('Review class changes');
        $confirmation = $this->confirmation($preview);
        $this->assertSame(app(ResultDocument::class)->project($old), $access->view('old-grant', $token));
        $this->assertSame($mark->revision, $mark->fresh()->revision);
        $this->assertSame(0, AuditEvent::where('action', 'results.republished')->count());
        $this->postJson($url.'/confirm', ['confirmed' => 0] + $confirmation)->assertUnprocessable();
        $this->postJson($url.'/confirm', ['backup_confirmed' => 0] + $confirmation)->assertUnprocessable();
        $this->postJson($url.'/confirm', ['backup_reference' => $class->backup_reference] + $confirmation)->assertConflict();
        $ticket = session('publication_preview');
        $this->post($url.'/confirm', $confirmation + ['theory_mark' => '99'])->assertRedirect();
        $new = $old->fresh();
        $this->assertSame('40.00', $mark->fresh()->theory_mark);
        $this->assertSame('Verified', $mark->fresh()->status);
        $this->assertSame($mark->author_id, $mark->fresh()->author_id);
        $this->assertSame($mark->submitted_by, $mark->fresh()->submitted_by);
        $this->assertSame('120.00', $new->obtained_total);
        $this->assertSame('2.32', $new->gpa_display);
        $this->assertSame(1, $tie->fresh()->rank_number);
        $this->assertSame(3, $new->rank_number);
        $this->assertSame(2, $third->fresh()->rank_number);
        $this->assertNotSame($third->document_digest, $third->fresh()->document_digest);
        $this->assertSame('C', collect($new->document()['subjects'])->firstWhere('mark_id', $mark->id)['grade_code']);
        $this->assertEquals($preview->viewData('outputs')[$mark->participant_id]['document_snapshot']['totals'], $new->document()['totals']);
        $this->assertSame($class->grant_epoch + 1, $class->fresh()->grant_epoch);
        $this->assertSame($class->result_generation + 1, $class->fresh()->result_generation);
        $this->assertTrue($class->fresh()->isPublished());
        $this->assertSame(0, Session::whereNotNull('grant_result_id')->count());
        $this->assertSame($old->lookup_digest, $new->lookup_digest);
        try {
            $access->view('old-grant', $token);
            $this->fail('Replaced grant accepted');
        } catch (HttpExceptionInterface $error) {
            $this->assertSame(404, $error->getStatusCode());
        }
        $fresh = $access->issue('old-grant', $tuple);
        $this->assertSame(app(ResultDocument::class)->project($new), $access->view('old-grant', $fresh));
        $event = AuditEvent::findOrFail($mark->fresh()->audit_id);
        $this->assertSame('90.00', $event->before_data['theory_mark']);
        $this->assertSame('40.00', $event->after_data['theory_mark']);
        $this->assertSame($data['reason'], $event->reason);
        $this->assertSame($this->admin->id, $event->actor_id);
        $history = AuditEvent::where('correlation_id', $event->correlation_id);
        $this->assertSame(6, (clone $history)->count());
        $proof = $history->where('entity_type', 'StudentResult')->where('entity_id', $old->id)->sole();
        $restored = json_decode(Crypt::decryptString($proof->before_data['sealed']), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($old->document_digest, StudentResult::digest($restored));
        $this->postJson($url.'/confirm', $confirmation)->assertConflict();
        $this->withSession(['publication_preview' => $ticket])->postJson($url.'/confirm', $confirmation)->assertConflict();
        $this->postJson($url.'/preview', $data)->assertConflict();
    }

    public function test_guards_reject_unaudited_writes_invalid_proposals_and_teachers(): void
    {
        [$class, $mark, $url, $data] = $this->published();
        foreach ([['reason' => '  '], ['theory_mark' => '90'], ['theory_mark' => '101'], ['theory_absent' => 1], ['theory_mark' => null]] as $bad) {
            $this->postJson($url.'/preview', $bad + $data)->assertUnprocessable();
        }
        $this->postJson($url.'/confirm', ['token' => fake()->uuid(), 'confirmed' => 1, 'backup_confirmed' => 1, 'backup_reference' => 'X'])->assertConflict();
        $writes = [
            fn () => $class->marks()->whereKey($mark->id)->update(['revision' => $mark->revision + 1, 'theory_mark' => 5]),
            fn () => $class->studentResults()->update(['obtained_total' => 1]),
            fn () => $class->forceFill(['result_generation' => $class->result_generation + 1])->save(),
        ];
        foreach ($writes as $write) {
            try {
                $write();
                $this->fail('Direct publication write succeeded');
            } catch (QueryException $error) {
                $this->assertSame('45000', $error->getCode());
            }
        }
        $confirmation = $this->confirmation($this->post($url.'/preview', $data));
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->get($url)->assertForbidden();
        $this->postJson($url.'/preview', $data)->assertForbidden();
        $this->postJson($url.'/confirm', $confirmation)->assertForbidden();
        $this->assertSame('90.00', $mark->fresh()->theory_mark);
    }

    public function test_pending_preview_cannot_replace_a_newer_generation_and_absence_removes_rank(): void
    {
        [$class, $mark, $url, $input] = $this->published();
        $this->confirmation($this->post($url.'/preview', $input));
        $earlier = session('publication_preview');
        $absence = ['theory_mark' => null, 'theory_absent' => 1] + $input;
        $confirmation = $this->confirmation($this->post($url.'/preview', $absence));
        $this->post($url.'/confirm', $confirmation)->assertRedirect();
        $this->withSession(['publication_preview' => $earlier])
            ->postJson($url.'/confirm', ['token' => $earlier['token'], 'backup_reference' => 'LATER'] + $confirmation)
            ->assertConflict();
        $result = $class->studentResults()->where('participant_id', $mark->participant_id)->sole();
        $this->assertSame('NG', $result->result_status);
        $this->assertNull($result->gpa_display);
        $this->assertNull($result->rank_number);
        $this->assertTrue($mark->fresh()->theory_absent);
        $this->assertNull($mark->fresh()->theory_mark);
        $this->assertSame($class->result_generation + 1, $class->fresh()->result_generation);
    }

    public function test_trigger_only_migration_is_reversible(): void
    {
        $migration = require glob(database_path('migrations/*guard_published_corrections.php'))[0];
        $definitions = fn () => DB::table('information_schema.TRIGGERS')->whereRaw('TRIGGER_SCHEMA=DATABASE()')
            ->orderBy('TRIGGER_NAME')->pluck('ACTION_STATEMENT', 'TRIGGER_NAME')->all();
        $current = $definitions();
        $migration->down();
        $original = $definitions();
        $this->assertSameSize($current, $original);
        $this->assertCount(3, array_diff_assoc($current, $original));
        $migration->up();
        $this->assertSame($current, $definitions());
        $this->assertCount(19, DB::select('SHOW TABLES'));
    }

    public function test_late_failure_rolls_back_source_documents_publication_and_audit(): void
    {
        [$class, $mark, $url, $data] = $this->published();
        $snapshot = fn () => [$mark->fresh()->audit_id, $mark->fresh()->theory_mark, $class->fresh()->grant_epoch,
            $class->fresh()->input_digest, $class->studentResults()->orderBy('id')->pluck('document_digest')->all(),
            AuditEvent::count(), $this->examRevision()];
        $old = $snapshot();
        $confirmation = $this->confirmation($this->post($url.'/preview', $data));
        DB::unprepared("CREATE TRIGGER reject_replacement BEFORE UPDATE ON exam_classes FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic final failure'");
        $this->withoutExceptionHandling();
        try {
            $this->post($url.'/confirm', $confirmation);
            $this->fail('Late failure ignored.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Synthetic final failure', $e->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER reject_replacement');
        }
        $this->assertSame($old, $snapshot());
    }
}
