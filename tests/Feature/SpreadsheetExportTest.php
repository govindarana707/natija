<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\PublishedResultTestCase;

class SpreadsheetExportTest extends PublishedResultTestCase
{
    private function rows($response): array
    {
        $response->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = tempnam(sys_get_temp_dir(), 'natija_export_');
        try {
            file_put_contents($path, $response->getContent());
            $book = (new Xlsx)->load($path);
            $this->assertContains('_NATIJA_EXPORT', $book->getSheetNames());
            $rows = $book->getSheet(0)->toArray(null, false, false, false);
            $book->disconnectWorksheets();

            return $rows;
        } finally {
            unlink($path);
        }
    }

    public function test_authorized_student_marks_result_and_merit_exports_pin_sources_and_escape_formulas(): void
    {
        $class = $this->verifiedRun();
        $this->post('/admin/results/publication', $this->publicationPayload($class))->assertRedirect();
        $classId = $this->f['class'];
        $results = $this->rows($this->get('/admin/exports/results?exam_class_id='.$classId));
        $this->assertCount(5, $results);
        $this->assertStringContainsString('PUBLISHED', $results[1][11]);
        $merit = $this->rows($this->get('/admin/exports/merit?exam_class_id='.$classId.'&result_generation='.$class->result_generation));
        $this->assertSame(['1', '1', '3'], array_column(array_slice($merit, 1), 9));
        $marks = $this->rows($this->get('/admin/exports/marks?exam_subject_id='.$this->resultSubjects[0].'&section_label='.$this->resultCohorts[0]));
        $this->assertSame('90.00', $marks[1][3]);
        $this->assertSame(['Student ID', 'Name', 'Roll', 'Theory', 'Theory Absent', 'Source'], $marks[0]);
        $this->assertStringContainsString('PUBLISHED', $marks[1][5]);
        DB::table('students')->where('id', $this->f['student'])->update(['full_name' => '=1+1']);
        $students = $this->rows($this->get('/admin/exports/students?search=ST000001'));
        $this->assertSame('=1+1', $students[1][1]);
        $this->assertDatabaseHas('audit_events', ['action' => 'export.students']);
        $this->post('/admin/results/publication', $this->publicationPayload($class, ['action' => 'withdraw', 'withdrawal_category' => 'incorrect']))->assertRedirect();
        $historical = $this->rows($this->get('/admin/exports/results?exam_class_id='.$classId.'&result_generation='.$class->result_generation));
        $this->assertStringStartsWith('WITHDRAWN', $historical[1][11]);
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->get('/admin/exports/students')->assertForbidden();
        $this->get('/teacher/exports/results?exam_class_id='.$classId)->assertNotFound();
        $this->get('/teacher/exports/students?assignment_id=999')->assertForbidden();
    }
}
