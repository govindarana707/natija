<?php

namespace Tests\Feature;

use App\Models\ExamClass;
use App\Models\ResultAccessGrant;
use App\Models\ResultLookupKey;
use App\Services\Results\LookupKeyMaintenance;
use App\Services\Results\PublicResultAccess;
use App\Services\Students\CorrectStudent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\PublishedResultTestCase;

class LookupMaintenanceTest extends PublishedResultTestCase
{
    private function publication(): array
    {
        foreach (['synthetic-session', 'rotation-session', 'cleanup-session', 'new-session'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'payload' => '', 'last_activity' => time()]);
        }
        $run = $this->verifiedRun();
        $this->post('/admin/results/publication', $this->publicationPayload($run))->assertRedirect();
        $result = $run->studentResults()->with('participant.student', 'participant.currentSymbol')->firstOrFail();

        return [$run, $result, ['code' => 'EXM000002', 'symbol' => $result->identity_snapshot['symbol'], 'dob' => $result->participant->student->dob->toDateString()]];
    }

    public function test_published_dob_rekey_preserves_snapshot_and_revokes_old_grant(): void
    {
        [$run,$result,$tuple] = $this->publication();
        $access = app(PublicResultAccess::class);
        $token = $access->issue('synthetic-session', $tuple);
        $student = $result->participant->student;
        $snapshot = $result->identity_snapshot;
        $class = ExamClass::findOrFail($result->exam_class_id);
        $source = $class->source_revision;
        $data = $student->only(['full_name', 'gender', 'guardian_name', 'guardian_contact', 'student_contact', 'address', 'email']) + ['dob' => '2009-01-01', 'admission_date' => $student->admission_date->toDateString(), 'reason' => 'Corrected official AD birth date', 'expected_revision' => $student->identity_revision];
        app(CorrectStudent::class)->apply($this->admin->id, 1, $student->id, $data);
        $this->assertNotNull(ResultAccessGrant::sole()->revoked_at);
        $this->assertSame($snapshot, $result->fresh()->identity_snapshot);
        $this->assertSame($source + 1, $class->fresh()->source_revision);
        $this->assertSame($class->current_publication_id, $class->fresh()->current_publication_id);
        $this->assertSame(2, ResultLookupKey::where('student_result_id', $result->id)->count());
        foreach ([fn () => $access->view('synthetic-session', $token), fn () => $access->issue('synthetic-session', $tuple)] as $operation) {
            try {
                $operation();
                $this->fail('Old lookup/grant should fail');
            } catch (HttpExceptionInterface $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        }
        $newToken = $access->issue('synthetic-session', array_replace($tuple, ['dob' => '2009-01-01']));
        $sheet = $access->view('synthetic-session', $newToken);
        $this->assertSame($snapshot['full_name'], $sheet['identity']['full_name']);
    }

    public function test_versioned_rotation_coverage_prune_grant_invalidation_and_confidentiality(): void
    {
        [, $result,$tuple] = $this->publication();
        app(PublicResultAccess::class)->issue('rotation-session', $tuple);
        $keys = config('result_lookup.keys');
        $keys['v3'] = base64_encode(str_repeat('c', 32));
        config(['result_lookup.keys' => $keys]);
        $data = ['mode' => 'stage', 'active_version' => 'v2', 'key_versions' => ['v1', 'v2', 'v3'], 'reason' => 'Approved rotation', 'confirmed' => 1];
        $service = app(LookupKeyMaintenance::class);
        $first = $service->apply($this->admin->id, 1, $data);
        $this->assertSame(4, $first['created']);
        $this->assertNotNull(ResultAccessGrant::sole()->revoked_at);
        $second = $service->apply($this->admin->id, 1, $data);
        $this->assertSame(0, $second['created']);
        $this->get('/admin/lookup-keys')->assertOk()->assertDontSee($keys['v3']);
        config(['result_lookup.active_version' => 'v3', 'result_lookup.keys' => ['v3' => $keys['v3']]]);
        $data = array_replace($data, ['mode' => 'prune', 'active_version' => 'v3', 'key_versions' => ['v3']]);
        $outcome = $service->apply($this->admin->id, 1, $data);
        $this->assertSame(8, $outcome['removed']);
        $this->assertSame(['v3'], ResultLookupKey::distinct()->pluck('key_version')->all());
        $this->assertNotEmpty(app(PublicResultAccess::class)->issue('new-session', $tuple));
        $audit = DB::table('audit_events')->where('action', 'like', 'lookup.keys_%')->pluck('after_data')->implode('');
        $this->assertStringNotContainsString($keys['v3'], $audit);
        $this->assertStringNotContainsString(bin2hex(ResultLookupKey::first()->lookup_digest), $audit);
        config(['result_lookup.keys' => ['v3' => base64_encode(str_repeat('d', 32))]]);
        try {
            $service->apply($this->admin->id, 1, array_replace($data, ['mode' => 'stage']));
            $this->fail('Same version secret replacement rejected');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->get('/admin/lookup-keys')->assertForbidden();
        $this->post('/admin/lookup-keys', $data)->assertForbidden();
    }

    public function test_rotation_audit_failure_rolls_back_and_cleanup_respects_microseconds(): void
    {
        [,,$tuple] = $this->publication();
        app(PublicResultAccess::class)->issue('cleanup-session', $tuple);
        $grant = ResultAccessGrant::sole();
        $keys = config('result_lookup.keys');
        $keys['v3'] = base64_encode(str_repeat('c', 32));
        config(['result_lookup.keys' => $keys]);
        DB::unprepared("CREATE TRIGGER test_lookup_audit_failure BEFORE INSERT ON audit_events FOR EACH ROW BEGIN IF NEW.action='lookup.keys_stage' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='lookup audit failure'; END IF; END");
        try {
            app(LookupKeyMaintenance::class)->apply($this->admin->id, 1, ['mode' => 'stage', 'active_version' => 'v2', 'key_versions' => array_keys($keys), 'reason' => 'Rollback test']);
            $this->fail('Rollback expected');
        } catch (QueryException $e) {
            $this->assertStringContainsString('lookup audit failure', $e->getMessage());
        }
        $this->assertDatabaseCount('result_lookup_keys', 8);
        $this->assertNull($grant->fresh()->revoked_at);
        $this->travelTo($grant->expires_at->subMicrosecond());
        $this->artisan('results:cleanup-grants')->assertSuccessful();
        $this->assertDatabaseCount('result_access_grants', 1);
        $this->travelTo($grant->expires_at);
        $this->artisan('results:cleanup-grants')->assertSuccessful();
        $this->assertDatabaseCount('result_access_grants', 0);
    }
}
