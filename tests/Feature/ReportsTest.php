<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\PublishedResultTestCase;

class ReportsTest extends PublishedResultTestCase
{
    public function test_only_current_verified_results_supply_metrics_sections_subjects_and_existing_ranks(): void
    {
        $this->get('/admin/reports')->assertOk()->assertSee('No current verified')->assertDontSee('Export Excel')
            ->assertDontSee('Frontend preview')->assertDontSee('mock');
        $class = $this->verifiedRun();
        $url = '/admin/reports?session_id='.$class->session_id.'&exam_id='.$class->exam_id;
        $page = $this->get($url)->assertOk()->assertSee('Export Excel')->assertSee('75.00%')
            ->assertSee('Class merit lists')->assertSee('Verified')->assertSee('Average GPA')->assertSee('report-section');
        $this->assertSame([4, 3, 1, '75.00%', '3.65'], $page->viewData('summary'));
        $this->assertCount(1, $page->viewData('classRows'));
        $this->assertSame([1, 1, 3], $page->viewData('merit')->pluck(2)->all());
        $this->assertCount(2, $page->viewData('subjectRows'));
        $this->assertSame(['100.00', 4, '72.25', '90.00', '34.00', '75.00%'], array_slice($page->viewData('subjectRows')[0], 1));
        $subject = array_key_first($page->viewData('subjects'));
        $one = $this->get($url.'&class_id='.$class->class_id.'&subject_id='.$subject)->assertOk();
        $this->assertCount(1, $one->viewData('subjectRows'));
        $this->assertSame($page->viewData('summary'), $one->viewData('summary'));
        $sections = collect($page->viewData('sections'));
        $this->assertCount(2, $sections);
        $filtered = $this->get($url.'&section_label='.$sections->last())->assertOk();
        $this->assertSame(2, $filtered->viewData('summary')[0]);
        $this->assertContains(3, $filtered->viewData('merit')->pluck(2)->all());
        $this->get($url.'&section_label=UNKNOWN')->assertUnprocessable();
        $this->get($url.'&subject_id=99999')->assertUnprocessable();
        $this->get($url.'&class_id=99999')->assertUnprocessable();
        $this->get('/admin/reports?exam_id='.$class->exam_id.'&session_id='.$this->academicSession('2084'))->assertUnprocessable();
    }

    public function test_publication_changes_invalidate_export_links_and_withdrawal_removes_all_outputs(): void
    {
        $class = $this->verifiedRun();
        $url = '/admin/reports?exam_id='.$class->exam_id;
        $initial = $this->get($url)->assertOk();
        $this->post('/admin/results/publication', $this->publicationPayload($class))->assertRedirect();
        $this->get($url.'&export=xlsx&revision='.$initial->viewData('revision'))->assertConflict();
        $page = $this->get($url)->assertOk()->assertSee('Published');
        $download = $url.'&export=xlsx&revision='.$page->viewData('revision');
        $response = $this->get($download)->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $file = tempnam(sys_get_temp_dir(), 'report-');
        try {
            file_put_contents($file, $response->getContent());
            $book = (new Xlsx)->load($file);
            $this->assertSame(['Summary', 'Classes', 'Subjects', 'Merit', '_NATIJA_EXPORT'], $book->getSheetNames());
            $this->assertSame('75.00%', $book->getSheetByName('Summary')->getCell('D2')->getValue());
            $this->assertSame('Published', $book->getSheetByName('Classes')->getCell('B2')->getValue());
            $this->assertSame(4, $book->getSheetByName('Merit')->getHighestRow());
            $this->assertSame('3', $book->getSheetByName('Merit')->getCell('C4')->getValue());
            $book->disconnectWorksheets();
        } finally {
            unlink($file);
        }
        $this->assertSame(1, AuditEvent::where('action', 'export.reports')->count());
        $this->post('/admin/results/publication', $this->publicationPayload($class, ['action' => 'withdraw', 'withdrawal_category' => 'incorrect']))->assertRedirect();
        $this->get($url)->assertOk()->assertSee('No current verified')->assertDontSee('Export Excel');
        $this->get($download)->assertConflict();
        $this->assertSame(1, AuditEvent::where('action', 'export.reports')->count());
    }

    public function test_processed_marks_and_unauthorized_requests_never_produce_reports(): void
    {
        $this->prepareResultSource();
        $this->openProcessing();
        $this->post('/admin/results/process', $this->resultPayload())->assertRedirect();
        $this->get('/admin/reports?exam_id='.$this->f['exam'])->assertOk()->assertSee('No current verified')
            ->assertDontSee('Export Excel')->assertDontSee('ST000002');
        $this->get('/admin/reports?export=xlsx')->assertConflict();
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->get('/admin/reports')->assertForbidden();
        $this->get('/admin/reports?export=xlsx')->assertForbidden();
        $this->assertSame(0, DB::table('audit_events')->where('action', 'export.reports')->count());
    }

    public function test_reports_are_unavailable_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->get('/admin/reports')->assertNotFound();
    }
}
