<?php

namespace Tests\Feature;

use App\Models\ExamClass;
use App\Services\Results\PublicationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\PublishedResultTestCase;

class ResultPublicationTest extends PublishedResultTestCase
{
    public function test_publication_attestation_keys_snapshot_history_and_explicit_withdrawal(): void
    {
        $class = $this->verifiedRun();
        foreach (['backup_confirmed' => 0, 'backup_reference' => '', 'confirmed' => 0] as $field => $value) {
            $this->postJson('/admin/results/publication', $this->publicationPayload($class, [$field => $value]))->assertUnprocessable();
        }
        $snapshot = $class->studentResults()->first()->document()['identity'];
        $payload = $this->publicationPayload($class);
        $url = '/admin/results?exam_id='.$class->exam_id.'&exam_class_id='.$class->id;
        $this->get($url)->assertOk()->assertSee('Publish class results')->assertSee('name="backup_confirmed"', false)
            ->assertSee('name="backup_reference"', false)->assertDontSee('Verify Class Results')->assertDontSee('name="request_key"', false);
        $this->post('/admin/results/publication', $payload)->assertRedirect();
        $this->get($url)->assertOk()->assertSee('Published')->assertSee('Withdraw class results')
            ->assertSee('Merit List')->assertSee('170.00')->assertSee('Export Results')
            ->assertDontSee('name="backup_confirmed"', false)->assertDontSee('Verify Class Results')
            ->assertDontSee('name="request_key"', false)->assertDontSee('value="publish"', false);
        $publication = $class->fresh();
        $this->assertSame('Published', $publication->fresh()->result_state);
        $this->get('/admin/marks-entry?exam_id='.$class->exam_id)
            ->assertOk()->assertSee('Marks overview')->assertSee('Published')->assertSee('id="marks-section"', false)
            ->assertSee('<th scope="col">Section</th>', false)
            ->assertViewHas('overview', fn ($page) => $page->pluck('section_label')->unique()->values()->all() === ['A', 'B']
                && $page->every(fn ($row) => $row->student_count === 2 && (int) $row->entered_count === 2 && (int) $row->verified_count === 2));
        $this->get('/admin/marks-entry?exam_subject_id='.$this->f['examSubject'].'&section_label=A')
            ->assertOk()->assertSee('Read-only:')->assertSee('Verified')->assertSee('Student marks')
            ->assertSee('Read-only: Published')->assertSee('Export Excel')
            ->assertSee('data-marks-component="theory"', false)->assertDontSee('data-marks-component="practical"', false)
            ->assertSee('aria-valuetext="2 / 2 complete"', false)
            ->assertDontSee('data-live-marks-form', false)->assertDontSee('id="marks-heading"', false)
            ->assertDontSee('Save Draft')->assertDontSee('Upload and Validate')->assertDontSee('Authorize Correction');
        $this->assertSame(4, DB::table('student_results')->whereNotNull('lookup_digest')->count());
        $audit = DB::table('audit_events')->where('action', 'results.published')->sole();
        $evidence = json_decode($audit->after_data, true)['manual_backup_attestation'];
        $this->assertSame('TEST-BACKUP-001', $evidence['reference']);
        $this->assertSame($this->admin->id, $evidence['actor_id']);
        $this->assertSame($class->result_generation, $evidence['result_generation']);
        $this->assertNotEmpty($evidence['attested_at']);
        $this->postJson('/admin/results/publication', $payload)->assertConflict();
        $this->postJson('/admin/results/publication', $this->publicationPayload($class))->assertConflict();
        $this->assertSame('Published', $publication->fresh()->result_state);
        DB::unprepared("CREATE TRIGGER reject_withdrawal_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic withdrawal failure'");
        $this->postJson('/admin/results/publication', $this->publicationPayload($class, ['action' => 'withdraw', 'withdrawal_category' => 'incorrect']))->assertStatus(500);
        $this->assertSame('Published', $publication->fresh()->result_state);
        $this->assertSame(4, DB::table('student_results')->whereNotNull('lookup_digest')->count());
        DB::unprepared('DROP TRIGGER reject_withdrawal_audit');
        $this->post('/admin/results/publication', $this->publicationPayload($class, ['action' => 'withdraw', 'withdrawal_category' => 'incorrect']))->assertRedirect();
        $this->get($url)->assertOk()->assertSee('Publication withdrawn')->assertSee('170.00')
            ->assertDontSee('name="backup_confirmed"', false)->assertDontSee('name="request_key"', false)
            ->assertDontSee('name="withdrawal_category"', false);
        $this->assertFalse(ExamClass::find($this->f['class'])->isPublished());
        $this->assertSame(1, ExamClass::whereNotNull('published_at')->count());
        $this->assertSame(0, DB::table('student_results')->whereNotNull('lookup_digest')->count());
        $this->assertSame($snapshot, $class->studentResults()->first()->document()['identity']);
    }

    public function test_readiness_role_revision_and_audit_failure_block_atomic_publication(): void
    {
        $class = $this->verifiedRun();
        $this->postJson('/admin/results/publication', $this->publicationPayload($class, ['source_revision' => 999]))->assertConflict();
        DB::unprepared("CREATE TRIGGER reject_publication_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic publication failure'");
        $this->postJson('/admin/results/publication', $this->publicationPayload($class))->assertStatus(500);
        $this->assertSame(0, ExamClass::whereNotNull('published_at')->count());
        $this->assertSame(0, DB::table('student_results')->whereNotNull('lookup_digest')->count());
        $this->assertFalse(ExamClass::find($this->f['class'])->isPublished());
        DB::unprepared('DROP TRIGGER reject_publication_audit');
        $c = config('database.connections.academic_testing');
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'], $c['username'], $c['password']);
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM examinations WHERE id='.(int) $this->f['exam'].' FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        try {
            app(PublicationService::class)->apply($this->admin->id, 1, $this->f['exam'], $this->f['class'], $this->publicationPayload($class));
            $this->fail('Expected publication lock contention');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            $pdo->rollBack();
        }
        $this->assertSame(0, ExamClass::whereNotNull('published_at')->count());
        $this->rejected(fn () => DB::table('exam_classes')->where('id', $this->f['class'])->increment('source_revision'), 1644, 'Frozen class source');
        $this->postJson('/admin/results/publication', $this->publicationPayload($class, ['source_revision' => 999]))->assertConflict();
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->postJson('/admin/results/publication', $this->publicationPayload($class))->assertForbidden();
    }
}
