<?php

namespace Tests\Feature;

use App\Models\Session;
use App\Services\Results\ResultDocument;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\PublishedResultTestCase;

class MarksheetPdfTest extends PublishedResultTestCase
{
    public function test_real_pdf_uses_sealed_snapshots_and_public_grants_recheck_withdrawal(): void
    {
        $class = $this->verifiedRun();
        $result = $class->studentResults()->where('result_status', 'Pass')->orderBy('participant_id')->firstOrFail();
        $pdf = $this->get('/admin/marksheets/'.$result->id.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $sheet = app(ResultDocument::class)->project($result, 'UNPUBLISHED');
        $html = view('pdf.marksheet', compact('sheet'))->render();
        $this->assertStringContainsString('Result Test Examination', $html);
        $this->assertStringContainsString($result->document()['identity']['symbol'], $html);
        $this->assertStringContainsString('3.92', $html);
        $this->assertStringContainsString('UNPUBLISHED', $html);
        $this->assertStringNotContainsString('guardian', $html);
        $this->get('/results/pdf')->assertNotFound();
        $this->post('/admin/results/publication', $this->publicationPayload($class))->assertRedirect();
        DB::table('students')->where('id', $result->participant->student_id)->update(['full_name' => 'Changed current identity']);
        $this->assertSame($sheet['identity'], app(ResultDocument::class)->project($result)['identity']);
        config(['session.encrypt' => true, 'session.driver' => 'database', 'session.connection' => 'academic_testing']);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $this->get('/results')->assertOk();
        $this->withCookie(config('session.cookie'), app('session.store')->getId());
        $this->post('/results', ['examination' => 'EXM000002', 'symbol' => $result->document()['identity']['symbol'], 'dob' => '2010-01-01'])->assertRedirect('/results/view');
        $public = $this->get('/results/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $public->getContent());
        $this->get('/results/view')->assertOk()->assertSee('Download PDF');
        $grant = Session::whereNotNull('grant_result_id')->sole();
        $this->travelTo($grant->grant_expires_at);
        $this->get('/results/pdf')->assertNotFound();
        $this->travelTo($grant->grant_issued_at);
        $this->withSession(['staff_auth_version' => 1]);
        $this->post('/admin/results/publication', $this->publicationPayload($class, ['action' => 'withdraw', 'withdrawal_category' => 'incorrect']))->assertRedirect();
        $this->get('/results/pdf')->assertNotFound();
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->get('/admin/marksheets/'.$result->id.'/pdf')->assertForbidden();
    }
}
