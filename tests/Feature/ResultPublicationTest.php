<?php

namespace Tests\Feature;

use App\Models\ExamClass;
use App\Models\Publication;
use App\Services\Results\PublicationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\PublishedResultTestCase;

class ResultPublicationTest extends PublishedResultTestCase
{
    public function test_publication_attestation_keys_snapshot_history_and_explicit_withdrawal(): void
    {
        $run = $this->verifiedRun();
        foreach (['backup_confirmed' => 0, 'backup_reference' => '', 'confirmed' => 0] as $field => $value) {
            $this->postJson('/admin/results/publication', $this->publicationPayload($run, [$field => $value]))->assertUnprocessable();
        }
        $snapshot = $run->studentResults()->first()->identity_snapshot;
        $payload = $this->publicationPayload($run);
        $this->post('/admin/results/publication', $payload)->assertRedirect();
        $publication = Publication::sole();
        $this->assertSame($publication->id, ExamClass::find($this->f['class'])->current_publication_id);
        $this->assertDatabaseCount('result_lookup_keys', 8);
        $audit = DB::table('audit_events')->where('action', 'results.published')->sole();
        $evidence = json_decode($audit->after_data, true)['manual_backup_attestation'];
        $this->assertSame('TEST-BACKUP-001', $evidence['reference']);
        $this->assertSame($this->admin->id, $evidence['actor_id']);
        $this->assertSame($run->id, $evidence['result_run_id']);
        $this->assertNotEmpty($evidence['attested_at']);
        $this->postJson('/admin/results/publication', $payload)->assertConflict();
        $this->postJson('/admin/results/publication', $this->publicationPayload($run))->assertConflict();
        $this->assertSame($publication->id, ExamClass::find($this->f['class'])->current_publication_id);
        DB::unprepared("CREATE TRIGGER reject_withdrawal_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic withdrawal failure'");
        $this->postJson('/admin/results/publication', $this->publicationPayload($run, ['action' => 'withdraw']))->assertStatus(500);
        $this->assertSame($publication->id, ExamClass::find($this->f['class'])->current_publication_id);
        $this->assertDatabaseCount('result_lookup_keys', 8);
        DB::unprepared('DROP TRIGGER reject_withdrawal_audit');
        $this->post('/admin/results/publication', $this->publicationPayload($run, ['action' => 'withdraw']))->assertRedirect();
        $this->assertNull(ExamClass::find($this->f['class'])->current_publication_id);
        $this->assertDatabaseCount('publications', 1);
        $this->assertDatabaseCount('result_lookup_keys', 0);
        $this->assertSame($snapshot, $run->studentResults()->first()->identity_snapshot);
    }

    public function test_readiness_role_revision_and_audit_failure_block_atomic_publication(): void
    {
        $run = $this->verifiedRun();
        $this->postJson('/admin/results/publication', $this->publicationPayload($run, ['source_revision' => 999]))->assertConflict();
        DB::unprepared("CREATE TRIGGER reject_publication_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic publication failure'");
        $this->postJson('/admin/results/publication', $this->publicationPayload($run))->assertStatus(500);
        $this->assertDatabaseCount('publications', 0);
        $this->assertDatabaseCount('result_lookup_keys', 0);
        $this->assertNull(ExamClass::find($this->f['class'])->current_publication_id);
        DB::unprepared('DROP TRIGGER reject_publication_audit');
        $c = config('database.connections.academic_testing');
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'], $c['username'], $c['password']);
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM examinations WHERE id='.(int) $this->f['exam'].' FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        try {
            app(PublicationService::class)->apply($this->admin->id, 1, $this->f['exam'], $this->f['class'], $this->publicationPayload($run));
            $this->fail('Expected publication lock contention');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            $pdo->rollBack();
        }
        $this->assertDatabaseCount('publications', 0);
        DB::table('exam_classes')->where('id', $this->f['class'])->increment('source_revision');
        $this->postJson('/admin/results/publication', $this->publicationPayload($run))->assertConflict();
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->postJson('/admin/results/publication', $this->publicationPayload($run))->assertForbidden();
    }
}
