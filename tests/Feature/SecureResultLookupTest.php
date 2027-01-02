<?php

namespace Tests\Feature;

use App\Models\ExamClass;
use App\Models\Session;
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
        // The same student also sat an unpublished exam with the same session symbol.
        $participant = $result->participant;
        $other = DB::table('exam_classes')->where('exam_id', DB::table('examinations')->where('code', 'EXM000001')->value('id'))->sole();
        $otherClass = DB::table('exam_classes')->insertGetId($this->examClassRow(
            $other->exam_id, $other->session_id, $participant->class_id
        ));
        DB::table('exam_participants')->insert($participant->only([
            'student_id', 'class_id', 'enrollment_id', 'section_label', 'reason', 'recorded_by',
            'symbol', 'allocation_mode', 'allocation_bs_year', 'allocated_by', 'allocated_at',
        ]) + [
            'exam_id' => $other->exam_id, 'exam_class_id' => $otherClass,
            'identity_snapshot' => json_encode($participant->identity_snapshot, JSON_THROW_ON_ERROR),
        ]);
        $this->unavailable(fn () => $access->issue('session-one', array_replace($tuple, ['code' => 'EXM000001'])));
        $token = $access->issue('session-one', $tuple);
        $grant = Session::whereNotNull('grant_result_id')->sole();
        $this->assertEquals(900, $grant->grant_issued_at->diffInSeconds($grant->grant_expires_at));
        $this->assertNotSame($token, $grant->getRawOriginal('grant_token_digest'));
        $sheet = $access->view('session-one', $token);
        $this->assertSame($result->document()['identity']['full_name'], $sheet['identity']['full_name']);
        $this->assertArrayNotHasKey('guardian_name', $sheet['identity']);
        $this->assertArrayNotHasKey('logo_path', $sheet['school']);
        $this->unavailable(fn () => $access->view('session-two', $token));
        $this->unavailable(fn () => $access->issue('session-one', array_replace($tuple, ['dob' => '2010-01-02'])));
        $previous = $token;
        $token = $access->issue('session-one', $tuple);
        $this->unavailable(fn () => $access->view('session-one', $previous));
        $grant = $grant->fresh();
        $this->assertSame(1, DB::table('sessions')->whereNotNull('grant_result_id')->count());
        foreach (['grant_result_id' => null, 'grant_epoch' => 0, 'grant_expires_at' => $grant->grant_expires_at->addSecond()->format('Y-m-d H:i:s.u')] as $field => $bad) {
            $this->rejected(fn () => DB::table('sessions')->where('id', $grant->id)->update([$field => $bad]), 3819, 'ck_grant_fields');
        }
        $this->rejected(fn () => DB::table('sessions')->where('id', $grant->id)->update(['grant_result_id' => 999999]), 1452, 'fk_session_current_result');

        $this->travelTo($grant->grant_expires_at);
        $this->unavailable(fn () => $access->view('session-one', $token));
        $this->travelTo($grant->grant_issued_at);
        DB::table('students')->where('id', $result->student_id)->increment('identity_revision');
        $this->unavailable(fn () => $access->view('session-one', $token));
        $this->unavailable(fn () => $access->issue('session-one', $tuple));
        $this->post('/admin/results/publication', $this->publicationPayload($class, ['action' => 'withdraw', 'withdrawal_category' => 'incorrect']))->assertRedirect();
        $this->assertNull($grant->fresh()->grant_result_id);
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
        config(['session.encrypt' => true, 'session.driver' => 'database', 'session.connection' => 'academic_testing']);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $this->get('/results')->assertOk();
        $this->withCookie(config('session.cookie'), app('session.store')->getId());
        $payload = ['examination' => 'EXM000002', 'symbol' => $result->document()['identity']['symbol'], 'dob' => '2010-01-01'];
        $this->post('/results', $payload)->assertRedirect('/results/view');
        $this->withCookie(config('session.cookie'), app('session.store')->getId());
        $this->get('/results/view')->assertOk()->assertSee('Result Test Examination')
            ->assertSee('Academic session: 2083')->assertSee($payload['symbol'])
            ->assertSee('3.92')->assertDontSee('MOCK PREVIEW')->assertHeader('Cache-Control', 'no-store, private');
        $store = app('session.store');
        $id = $store->getId();
        $current = DB::table('sessions')->where('id', $id)->sole();
        $this->assertNotNull($current->grant_result_id);
        $this->assertStringNotContainsString($store->get('result_access_token'), base64_decode($current->payload));
        $store->put('other', 'ordinary payload save');
        $store->save();
        $this->assertSame($current->grant_token_digest, DB::table('sessions')->where('id', $id)->value('grant_token_digest'));
        $store->regenerate();
        $this->assertNull(DB::table('sessions')->where('id', $id)->value('grant_result_id'));
        $store->save();
        $this->withCookie(config('session.cookie'), $store->getId());
        $this->get('/results/view')->assertNotFound();
        $this->post('/results', $payload)->assertRedirect('/results/view');
        $this->post('/results', array_replace($payload, ['symbol' => 'UNKNOWN']))->assertStatus(422)->assertSee(PublicResultAccess::ERROR);
        $this->get('/results/view')->assertNotFound()->assertSee(PublicResultAccess::ERROR);
        for ($i = 0; $i < 10; $i++) {
            $response = $this->post('/results', []);
        }
        $response->assertStatus(429);
        $this->assertSame(1, ExamClass::whereNotNull('published_at')->count());
    }
}
