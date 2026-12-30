<?php

namespace Tests\Feature;

use App\Models\ExamClass;
use App\Models\ResultAccessGrant;
use App\Services\Results\LookupIndex;
use App\Services\Results\PublicResultAccess;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\PublishedResultTestCase;

class SecureResultLookupTest extends PublishedResultTestCase
{
    private function unavailable(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Expected generic access denial');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(404, $e->getStatusCode());
            $this->assertSame(PublicResultAccess::ERROR, $e->getMessage());
        }
    }

    public function test_versioned_hmac_binary_index_session_expiry_identity_and_withdrawal_guards(): void
    {
        $class = $this->verifiedRun();
        $this->post('/admin/results/publication', $this->publicationPayload($class))->assertRedirect();
        $result = $class->studentResults()->where('result_status', 'Pass')->orderBy('participant_id')->firstOrFail();
        $index = app(LookupIndex::class);
        $tuple = $index->canonical(' exm000002 ', strtolower($result->document()['identity']['symbol']), '2010-01-01');
        $this->assertNotNull($tuple);
        $row = DB::table('student_results')->where('id', $result->id)->where('lookup_version', 'v2')->sole();
        $expected = hash_hmac('sha256', json_encode(['NATIJA-result-lookup-v1', 'v2', (string) $this->f['exam'], $tuple['symbol'], '2010-01-01']), str_repeat('b', 32), true);
        $this->assertSame($expected, $row->lookup_digest);
        $this->assertSame(32, strlen($row->lookup_digest));
        foreach (['session-one', 'session-two'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'payload' => '', 'last_activity' => time()]);
        }
        $access = app(PublicResultAccess::class);
        $token = $access->issue('session-one', $tuple);
        $grant = ResultAccessGrant::sole();
        $this->assertEquals(900, $grant->issued_at->diffInSeconds($grant->expires_at));
        $this->assertNotSame($token, $grant->getRawOriginal('token_digest'));
        $sheet = $access->view('session-one', $token);
        $this->assertSame($result->document()['identity']['full_name'], $sheet['identity']['full_name']);
        $this->assertArrayNotHasKey('guardian_name', $sheet['identity']);
        $this->assertArrayNotHasKey('logo_path', $sheet['school']);
        $this->unavailable(fn () => $access->view('session-two', $token));
        $this->unavailable(fn () => $access->issue('session-one', array_replace($tuple, ['dob' => '2010-01-02'])));
        $this->travelTo($grant->expires_at);
        $this->unavailable(fn () => $access->view('session-one', $token));
        $this->travelTo($grant->issued_at);
        DB::table('students')->where('id', $grant->student_id)->increment('identity_revision');
        $this->unavailable(fn () => $access->view('session-one', $token));
        $this->unavailable(fn () => $access->issue('session-one', $tuple));
        $this->post('/admin/results/publication', $this->publicationPayload($class, ['action' => 'withdraw', 'withdrawal_category' => 'incorrect']))->assertRedirect();
        $this->assertNotNull($grant->fresh()->revoked_at);
        $this->unavailable(fn () => $access->issue('session-one', $tuple));
        $this->assertSame(1, ExamClass::whereNotNull('published_at')->count());
    }

    public function test_public_routes_generic_errors_server_session_and_rate_limit(): void
    {
        $class = $this->verifiedRun();
        $this->post('/admin/results/publication', $this->publicationPayload($class))->assertRedirect();
        $result = $class->studentResults()->where('result_status', 'Pass')->orderBy('participant_id')->firstOrFail();
        foreach (['/', '/results'] as $url) {
            $this->get($url)->assertOk()->assertSee('Synthetic School')->assertSee('Staff Login')->assertDontSee('data-student-portal', false)->assertDontSee('guardian');
        }
        config(['session.driver' => 'database', 'session.connection' => 'academic_testing']);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $this->get('/results')->assertOk();
        $this->withCookie(config('session.cookie'), app('session.store')->getId());
        $payload = ['examination' => 'EXM000002', 'symbol' => $result->document()['identity']['symbol'], 'dob' => '2010-01-01'];
        $this->post('/results', $payload)->assertRedirect('/results/view');
        $this->withCookie(config('session.cookie'), app('session.store')->getId());
        $this->get('/results/view')->assertOk()->assertSee('Published A4 marksheet')->assertSee('170.00')->assertDontSee('MOCK PREVIEW')->assertHeader('Cache-Control', 'no-store, private');
        $this->post('/results', array_replace($payload, ['symbol' => 'UNKNOWN']))->assertStatus(422)->assertSee(PublicResultAccess::ERROR);
        $this->get('/results/view')->assertNotFound()->assertSee(PublicResultAccess::ERROR);
        for ($i = 0; $i < 10; $i++) {
            $response = $this->post('/results', []);
        }
        $response->assertStatus(429);
        $this->assertSame(1, ExamClass::whereNotNull('published_at')->count());
    }
}
