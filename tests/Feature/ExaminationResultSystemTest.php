<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Results\ResultDocument;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\PublishedResultTestCase;

class ExaminationResultSystemTest extends PublishedResultTestCase
{
    public function test_gpa_publication_and_reports(): void
    {
        $this->assertFormat('GPA', 'Grade point', 'Percentage', '3.92');
    }

    public function test_percentage_publication_and_reports(): void
    {
        $this->assertFormat('Percentage', 'Pass marks', 'GPA', '85.00%');
    }

    private function assertFormat(string $system, string $column, string $excluded, string $metric): void
    {
        $this->resultSystem = $system;
        $class = $this->verifiedRun();
        $exam = Examination::findOrFail($class->exam_id);
        $other = $system === 'GPA' ? 'Percentage' : 'GPA';
        $this->patchJson('/admin/examinations/'.$exam->id.'/result-system', [
            'result_system' => $other, 'expected_revision' => $exam->revision,
        ])->assertConflict();
        try {
            DB::table('examinations')->where('id', $exam->id)->update(['result_system' => $other]);
            $this->fail('Direct format changes must be blocked.');
        } catch (QueryException $error) {
            $this->assertSame('45000', $error->errorInfo[0]);
        }
        $this->assertSame($system, $exam->refresh()->result_system);
        $result = $class->studentResults()->where('result_status', 'Pass')->orderBy('participant_id')->firstOrFail();
        $this->assertSame($system, $result->document()['result_system']);
        $this->assertSame('3.92', $result->gpa_display);
        $this->assertSame('85.00', $result->percentage_display);
        $this->assertSame(1, $result->rank_number);
        $this->get('/admin/results?exam_id='.$class->exam_id.'&exam_class_id='.$class->id.'&result_generation='.$class->result_generation)
            ->assertOk()->assertSee($column)->assertDontSee('>'.$excluded.'<', false);
        $page = $this->get('/admin/reports?exam_id='.$exam->id.'&session_id='.$class->session_id)->assertOk()
            ->assertSee($system === 'GPA' ? 'Average GPA' : 'Average percentage');
        $this->assertNotContains($excluded, $page->viewData('headers')['Merit']);
        $this->assertCount(count($page->viewData('headers')['Subjects']), $page->viewData('subjectRows')[0]);
        $this->post('/admin/results/publication', $this->publicationPayload($class))->assertRedirect()->assertSessionHasNoErrors();
        $sheet = app(ResultDocument::class)->project($result->fresh());
        $html = view('pdf.marksheet', compact('sheet'))->render();
        foreach ([$system === 'GPA' ? 'Grade Point' : 'Full Marks', $metric] as $visible) {
            $this->assertStringContainsString($visible, $html);
        }
        foreach ([$excluded, 'Generation ', 'Source ', 'calculation_version', 'document_digest'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $html);
        }
        DB::table('academic_sessions')->where('id', $class->session_id)->update(['status' => 'Active']);
        $teacher = User::findOrFail(CombinedTeacherFixtures::create(['teacher_code' => 'TCH0311'])->id);
        $assignment = TeacherAssignment::forceCreate(['class_id' => $this->f['offering'], 'section_label' => 'A',
            'subject_id' => null, 'teacher_user_id' => $teacher->id, 'starts_at' => now()->subHour(),
            'status' => 'Active', 'assigned_by' => $this->admin->id, 'reason' => 'Synthetic academic duty']);
        $this->actingAs($teacher)->withSession(['staff_auth_version' => $teacher->auth_version]);
        $this->get('/teacher/classes/'.$assignment->id.'/results')->assertOk()->assertSee($column)->assertDontSee('>'.$excluded.'<', false);
        config(['session.encrypt' => true, 'session.driver' => 'database', 'session.connection' => 'academic_testing']);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $this->get('/results')->assertOk();
        $this->withCookie(config('session.cookie'), app('session.store')->getId());
        $this->post('/results', ['examination' => 'EXM000002', 'symbol' => $result->document()['identity']['symbol'], 'dob' => '2010-01-01'])->assertRedirect('/results/view');
        $this->get('/results/view')->assertOk()->assertSee($system === 'GPA' ? 'Grade Point' : 'Full Marks')->assertSee($metric)->assertDontSee('>'.$excluded.'<', false);
        $this->get('/results/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
