<?php

namespace Tests\Feature;

use App\Models\ExamClass;
use App\Models\Session;
use App\Models\StudentResult;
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
    private function maintenance(): void
    {
        app(LookupKeyMaintenance::class)->apply($this->admin->id, 1, [
            'mode' => 'pause', 'active_version' => 'v3', 'key_versions' => ['v3'], 'reason' => 'Pause for rotation',
        ]);
    }

    private function publication(): array
    {
        foreach (['synthetic-session', 'rotation-session', 'cleanup-session', 'new-session'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'payload' => '', 'last_activity' => time()]);
        }
        $run = $this->verifiedRun();
        $this->post('/admin/results/publication', $this->publicationPayload($run))->assertRedirect();
        $result = $run->studentResults()->with('participant.student')->firstOrFail();

        return [$run, $result, ['code' => 'EXM000002', 'symbol' => $result->document()['identity']['symbol'], 'dob' => $result->participant->student->dob->toDateString()]];
    }

    public function test_published_dob_rekey_preserves_snapshot_and_revokes_old_grant(): void
    {
        [$run,$result,$tuple] = $this->publication();
        $access = app(PublicResultAccess::class);
        $token = $access->issue('synthetic-session', $tuple);
        $student = $result->participant->student;
        $snapshot = $result->document()['identity'];
        $class = ExamClass::findOrFail($result->exam_class_id);
        $source = $class->source_revision;
        $data = $student->only(['full_name', 'gender', 'guardian_name', 'guardian_contact', 'student_contact', 'address', 'email']) + ['dob' => '2009-01-01', 'admission_date' => $student->admission_date->toDateString(), 'reason' => 'Corrected official AD birth date', 'expected_revision' => $student->identity_revision];
        app(CorrectStudent::class)->apply($this->admin->id, 1, $student->id, $data);
        $this->assertSame(0, Session::whereNotNull('grant_result_id')->count());
        $this->assertSame($snapshot, $result->fresh()->document()['identity']);
        $this->assertSame($source, $class->fresh()->source_revision);
        $this->assertSame($class->published_at?->toISOString(), $class->fresh()->published_at?->toISOString());
        $this->assertSame(1, StudentResult::whereKey($result->id)->whereNotNull('lookup_digest')->count());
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

    public function test_single_index_rekey_coverage_grant_invalidation_and_confidentiality(): void
    {
        [, $result,$tuple] = $this->publication();
        app(PublicResultAccess::class)->issue('rotation-session', $tuple);
        $keys = config('result_lookup.keys');
        $keys['v3'] = base64_encode(str_repeat('c', 32));
        config(['result_lookup.keys' => $keys, 'result_lookup.active_version' => 'v3']);
        $data = ['mode' => 'rekey', 'active_version' => 'v3', 'key_versions' => ['v3'], 'reason' => 'Approved maintenance rekey', 'confirmed' => 1];
        $service = app(LookupKeyMaintenance::class);
        $this->get('/admin/lookup-keys')->assertOk()->assertDontSee($keys['v3']);
        try {
            $service->apply($this->admin->id, 1, $data);
            $this->fail('Maintenance is mandatory');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->maintenance();
        $first = $service->apply($this->admin->id, 1, $data);
        $this->assertSame(4, $first['created']);
        $this->assertSame(4, $first['removed']);
        $this->assertSame(0, Session::whereNotNull('grant_result_id')->count());
        $second = $service->apply($this->admin->id, 1, array_replace($data, ['mode' => 'verify']));
        $this->assertSame(0, $second['created']);
        $this->assertSame(4, $second['coverage']);
        $this->assertSame(['v3'], StudentResult::distinct()->pluck('lookup_version')->all());
        try {
            app(PublicResultAccess::class)->issue('new-session', $tuple);
            $this->fail('Rotation stays closed until activation is verified.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        $service->apply($this->admin->id, 1, array_replace($data, ['mode' => 'resume']));
        $this->assertNotEmpty(app(PublicResultAccess::class)->issue('new-session', $tuple));
        $audit = DB::table('audit_events')->where('action', 'like', 'lookup.keys_%')->pluck('after_data')->implode('');
        $this->assertStringNotContainsString($keys['v3'], $audit);
        $this->assertStringNotContainsString(bin2hex(StudentResult::first()->lookup_digest), $audit);
        $this->maintenance();
        config(['result_lookup.keys' => ['v3' => base64_encode(str_repeat('d', 32))]]);
        try {
            $service->apply($this->admin->id, 1, array_replace($data, ['mode' => 'rekey']));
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
        $grant = Session::whereNotNull('grant_result_id')->sole();
        $keys = config('result_lookup.keys');
        $keys['v3'] = base64_encode(str_repeat('c', 32));
        config(['result_lookup.keys' => $keys, 'result_lookup.active_version' => 'v3']);
        $this->maintenance();
        DB::unprepared("CREATE TRIGGER test_lookup_audit_failure BEFORE INSERT ON audit_events FOR EACH ROW BEGIN IF NEW.action='lookup.keys_rekey' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='lookup audit failure'; END IF; END");
        try {
            app(LookupKeyMaintenance::class)->apply($this->admin->id, 1, ['mode' => 'rekey', 'active_version' => 'v3', 'key_versions' => ['v3'], 'reason' => 'Rollback test']);
            $this->fail('Rollback expected');
        } catch (QueryException $e) {
            $this->assertStringContainsString('lookup audit failure', $e->getMessage());
        }
        $this->assertSame(4, StudentResult::where('lookup_version', 'v2')->count());
        $this->assertNotNull($grant->fresh()->grant_result_id);
        $this->travelTo($grant->grant_expires_at->subMicrosecond());
        $this->artisan('results:cleanup-grants')->assertSuccessful();
        $this->assertSame(1, Session::whereNotNull('grant_result_id')->count());
        $this->travelTo($grant->grant_expires_at);
        $this->artisan('results:cleanup-grants')->assertSuccessful();
        $this->assertSame(0, Session::whereNotNull('grant_result_id')->count());
    }
}
